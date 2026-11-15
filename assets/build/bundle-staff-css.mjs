#!/usr/bin/env node
/**
 * PERF-001 staff CSS bundler.
 *
 * Reads assets/css/staff-css-bundles.json and writes concatenated bundles to
 * assets/css/dist/:
 *
 *   staff-core.<hash>.css      core_handles      (foundation + components + shell)
 *   route-<key>.<hash>.css     routes[<slug>]    (per-route surfaces subset)
 *   staff-overlays.<hash>.css  overlay_handles   (popups + legacy desktop + trailing)
 *   manifest.json              bundle inventory + source hashes (runtime contract)
 *
 * The hash is the one the manifest records (12 characters of the bundle's SHA-256), so a bundle's address changes
 * whenever its content does: a cache that ignores the query string and keeps stylesheets for ever can never serve an
 * old bundle for a new release. The manifest's "file" is the hashed path; PHP reads the name from it and nowhere
 * else (a bundle's plain name is kept in "name" for this script's --check).
 *
 * Concatenation ALWAYS follows the order of the "files" map, which is the
 * legacy per-file cascade order. Page load order core -> route -> overlays is
 * therefore one-to-one with the legacy cascade.
 *
 * All source files live exactly two directories below assets/ (assets/css/<dir>/<file>),
 * and dist/ is also two directories below assets/, so relative url() references
 * keep resolving to the same targets after concatenation.
 *
 * Usage: node assets/build/bundle-staff-css.mjs
 * Rollback: delete assets/css/dist/ (runtime falls back to the per-file cascade)
 * or set the mankai_portal_staff_css_bundles filter/option to off.
 */

import { createHash } from 'node:crypto';
import { mkdirSync, readFileSync, writeFileSync, rmSync, existsSync, statSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const pluginRoot = resolve(dirname(fileURLToPath(import.meta.url)), '..', '..');
const mapPath = join(pluginRoot, 'assets', 'css', 'staff-css-bundles.json');
const distDir = join(pluginRoot, 'assets', 'css', 'dist');

const map = JSON.parse(readFileSync(mapPath, 'utf8'));

// Audit B3-02 follow-up: a mapped source that is absent is a hard error unless
// the caller says otherwise. Declared here so buildBundle() can see it.
const allowMissing = process.argv.includes('--allow-missing');
const fileOrder = Object.keys(map.files);

function orderedSubset(handles) {
	const wanted = new Set(handles);
	return fileOrder.filter((h) => wanted.has(h));
}

/**
 * Guard against comment syntax that is harmless in a single file but fatal
 * after concatenation: an unclosed block comment swallows every later file in
 * the bundle, and a nested end-of-comment marker inside a block comment ends
 * that comment early.
 */
function assertCommentSafe(rel, css) {
	let i = 0;
	while (i < css.length) {
		if (css[i] === '/' && css[i + 1] === '*') {
			const open = i;
			const close = css.indexOf('*/', i + 2);
			if (close < 0) {
				const line = css.slice(0, open).split(/\n/).length;
				throw new Error(`${rel}:${line}: unclosed CSS comment (concat bundles would swallow later files)`);
			}
			i = close + 2;
			continue;
		}
		i += 1;
	}
}

function braceDepth(css) {
	let depth = 0;
	let inS = false;
	let inD = false;
	let inC = false;
	for (let i = 0; i < css.length; i++) {
		const ch = css[i];
		const n = css[i + 1];
		if (inC) {
			if (ch === '*' && n === '/') {
				inC = false;
				i++;
			}
			continue;
		}
		if (inS) {
			if (ch === '\\') {
				i++;
				continue;
			}
			if (ch === "'") inS = false;
			continue;
		}
		if (inD) {
			if (ch === '\\') {
				i++;
				continue;
			}
			if (ch === '"') inD = false;
			continue;
		}
		if (ch === '/' && n === '*') {
			inC = true;
			i++;
			continue;
		}
		if (ch === "'") {
			inS = true;
			continue;
		}
		if (ch === '"') {
			inD = true;
			continue;
		}
		if (ch === '{') depth++;
		if (ch === '}') depth--;
	}
	return depth;
}

function buildBundle(handles) {
	let css = '';
	const included = [];
	for (const handle of orderedSubset(handles)) {
		const rel = map.files[handle];
		const abs = join(pluginRoot, rel);
		if (!existsSync(abs)) {
			/*
			 * Audit B3-02 follow-up. This used to console.warn and continue, which
			 * is the one place in this function that does NOT fail — unbalanced
			 * braces and unsafe comments both throw. That inconsistency is a real
			 * hazard, because 12 of the sources in staff-css-bundles.json are
			 * UNTRACKED in git, including 6 of the 29 core_handles and
			 * shell/top-nav.css. On a clean clone those files are absent, and a
			 * rebuild would have produced bundles silently missing them — the staff
			 * UI losing its pagination, avatars, account panel, loader, command
			 * palette and top nav, with only a console.warn to say so. top-nav.css
			 * is force-loaded last precisely so the nav never falls back to the
			 * black WordPress menu strip; dropping it is exactly that regression.
			 *
			 * ARCH-001 already established the principle for the PHP manifest:
			 * never skip a required module silently. This applies it to the CSS
			 * pipeline. --allow-missing is the deliberate escape hatch for a build
			 * that genuinely expects a stripped source; it has to be asked for.
			 */
			if (!allowMissing) {
				throw new Error(
					`${rel}: mapped in staff-css-bundles.json but not on disk (handle ${handle}).\n` +
					`  A bundle built without it ships a staff UI missing that stylesheet.\n` +
					`  If the absence is deliberate, re-run with --allow-missing.`
				);
			}
			console.warn(`skip (missing, --allow-missing): ${rel}`);
			continue;
		}
		// Line endings follow the checkout (core.autocrlf), not the source: normalise them so
		// the bundle bytes and manifest hash are the same on every machine.
		const src = readFileSync( abs, 'utf8' )
			.replace( /^\uFEFF/, '' )
			.replace( /\r\n/g, '\n' );
		assertCommentSafe(rel, src);
		const depth = braceDepth(src);
		if (depth !== 0) {
			throw new Error(`${rel}: unbalanced braces (depth ${depth})`);
		}
		css += `/* == ${handle} :: ${rel} == */\n` + src + '\n';
		included.push(handle);
	}
	const bundleDepth = braceDepth(css);
	if (bundleDepth !== 0) {
		throw new Error(`bundle unbalanced braces after [${included.join(', ')}] (depth ${bundleDepth})`);
	}
	return { css, included };
}

const CHECK = process.argv.includes('--check');
const manifestPath = join(distDir, 'manifest.json');
const problems = [];
let priorManifest = null;
if (CHECK) {
	if (!existsSync(manifestPath)) {
		console.error('--check: assets/css/dist/manifest.json does not exist - run the builder.');
		process.exit(1);
	}
	priorManifest = JSON.parse(readFileSync(manifestPath, 'utf8'));
}

/**
 * Look up what the shipped manifest recorded for a bundle file name.
 */
function priorEntry(name) {
	if (!priorManifest) return null;
	const plain = ( entry ) =>
		entry && 'string' === typeof entry.file
			? entry.file
					.split( '/' )
					.pop()
					.replace( /\.[0-9a-f]{12}\.css$/, '.css' )
			: '';
	const all = [
		priorManifest.core,
		priorManifest.overlays,
		...Object.values( priorManifest.routes || {} ),
	];
	return all.find( ( entry ) => plain( entry ) === name ) || null;
}

function write(name, { css, included }) {
	const hash = createHash('sha256').update(css).digest('hex').slice(0, 12);
	const hashedName = name.replace( /\.css$/, `.${ hash }.css` );
	const out = join( distDir, hashedName );
	if (CHECK) {
		const prior = priorEntry(name);
		if (!prior) {
			problems.push(`${name}: not present in the shipped manifest`);
		} else {
			if (prior.hash !== hash) {
				problems.push(`${name}: content drift - shipped ${prior.hash}, sources now produce ${hash}`);
			}
			const priorHandles = Array.isArray(prior.handles) ? prior.handles : [];
			const missing = included.filter((h) => !priorHandles.includes(h));
			const extra = priorHandles.filter((h) => !included.includes(h));
			if (missing.length) problems.push(`${name}: handles never built -> ${missing.join(', ')}`);
			if (extra.length) problems.push(`${name}: handles shipped but no longer in the map -> ${extra.join(', ')}`);
			if (!existsSync(out)) {
				problems.push(`${name}: recorded in the manifest but absent from dist/`);
			} else {
				// Measured with LF line endings, like the manifest: a CRLF checkout is not an edit.
				const onDisk = Buffer.byteLength(
					readFileSync( out, 'utf8' ).replace( /\r\n/g, '\n' ),
					'utf8'
				);
				if ( onDisk !== prior.bytes ) {
					problems.push(
						`${ name }: dist file is ${ onDisk } bytes, manifest records ${ prior.bytes } (hand-edited?)`
					);
				}
			}
		}
		return {
			name,
			file: `assets/css/dist/${ hashedName }`,
			handles: included,
			bytes: Buffer.byteLength( css, 'utf8' ),
			hash,
		};
	}
	writeFileSync(out, css, 'utf8');
	// eslint-disable-next-line no-console -- command-line tool
	console.log(
		`${ hashedName }  ${ ( Buffer.byteLength( css, 'utf8' ) / 1024 ).toFixed( 1 ) } KB  ${ included.length } files  ${ hash }`
	);
	return {
		name,
		file: `assets/css/dist/${ hashedName }`,
		handles: included,
		bytes: Buffer.byteLength( css, 'utf8' ),
		hash,
	};
}

/*
 * Build EVERY bundle into memory before touching assets/css/dist.
 *
 * This used to rmSync the whole dist tree and then build. Any throw after that
 * point - an unbalanced brace, an unsafe comment, or (newly) a mapped source
 * missing from disk - left dist destroyed or half-written, so the site served a
 * staff UI with no CSS until somebody noticed and re-ran the builder. That is
 * exactly what happened once during the 2026-09-12 hardening pass: a build
 * raced a concurrent file deletion, threw, and left dist holding a single
 * stylesheet.
 *
 * The failure mode is not hypothetical and it is silent: the shipped bundles
 * are tracked in git, so the damage looks like an unexplained mass deletion
 * rather than a build error. Building first and writing last makes a failed
 * build a no-op.
 */
const built = {
	core: buildBundle(map.core_handles),
	overlays: buildBundle(map.overlay_handles),
	routes: {},
};
for (const [slug, handles] of Object.entries(map.routes)) {
	built.routes[slug] = buildBundle(handles);
}

// The manifest this build replaces: its "generated" stamp is kept when nothing else changed.
const lastManifest = existsSync( manifestPath )
	? JSON.parse( readFileSync( manifestPath, 'utf8' ) )
	: null;

if (!CHECK) {
	rmSync(distDir, { recursive: true, force: true });
	mkdirSync(distDir, { recursive: true });
}

const manifest = {
	generated: new Date().toISOString(),
	map_version: map.version,
	core: write('staff-core.css', built.core),
	overlays: write('staff-overlays.css', built.overlays),
	routes: {},
};

for (const [slug, handles] of Object.entries(map.routes)) {
	const key = slug === '_dashboard' ? 'dashboard' : slug;
	manifest.routes[slug] = write(`route-${key}.css`, built.routes[slug]);
}

// Audit B3-13: a handle present in `files` but assigned to no group is
// invisible to the manifest diff above - it appears on neither side, so
// --check passes clean while the stylesheet never reaches a browser. Assert
// the set relationship directly. cp-surfaces-assets-list was the only orphan
// of 126 when this was added.
{
	const grouped = new Set([
		...map.core_handles,
		...map.overlay_handles,
		...Object.values(map.routes).flat(),
	]);
	const orphans = Object.keys(map.files).filter((h) => !grouped.has(h));
	if (orphans.length) {
		const msg = `handles in "files" but in no group (they ship to nobody): ${orphans.join(', ')}`;
		if (CHECK) {
			problems.push(msg);
		} else {
			console.warn('WARNING: ' + msg);
		}
	}
	const missing = [...grouped].filter((h) => !map.files[h]);
	if (missing.length) {
		throw new Error(`handles grouped but absent from "files": ${missing.join(', ')}`);
	}
}

if (CHECK) {
	if (problems.length) {
		console.error(`\nassets/css/dist is STALE - ${problems.length} problem(s):\n`);
		for (const problem of problems) console.error('  - ' + problem);
		console.error('\nRebuild with: node assets/build/bundle-staff-css.mjs\n');
		process.exit(1);
	}
	console.log(`\n--check: dist is current with sources (${Object.keys(manifest.routes).length + 2} bundles verified).`);
} else {
	const unstamped = ( value ) =>
		JSON.stringify( { ...value, generated: '' } );
	if ( lastManifest && unstamped( lastManifest ) === unstamped( manifest ) ) {
		manifest.generated = lastManifest.generated;
	}
	writeFileSync(manifestPath, JSON.stringify(manifest, null, '\t') + '\n', 'utf8');
	console.log(`\nmanifest.json written (${Object.keys(manifest.routes).length} route bundles)`);
}
