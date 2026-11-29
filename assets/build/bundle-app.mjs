/* eslint-disable no-console -- command-line tool */
/**
 * Bundle the browser-rendered CRM (docs/implementation/browser-app/CONTRACT.md sections 4 and 5f).
 *
 * Usage: node assets/build/bundle-app.mjs [--check]
 *
 * Source: assets/js/src/app/ (readable, not minified), and each add-on's screens,
 * <add-on>/app/screens/<route>/index.js, when that add-on's folder is there. The plugin zip carries the built files in
 * assets/js/dist/app/ but not assets/js/src/app/ (.distignore): the source is published where the readme says, with this
 * file, and the build refuses to make a zip whose built files are not this build of it (build/build-zip.ps1 runs
 * --check). The published copy has no add-on folder, so its build splits the shared chunks and names the files differently
 * from the zip's (the add-on screens join the same run) and leaves out about 0.4 KB of shell code only add-on screens use;
 * the free screens it builds are the same code.
 * One esbuild run takes them all as entries, with code splitting, so an add-on screen shares the kit's chunks instead
 * of carrying a copy. Every name carries a hash of its content:
 *
 *   assets/js/dist/app/boot-<hash>.js            the entry the page loads as <script type="module">
 *   assets/js/dist/app/screens/<route>-<hash>.js one per free screen, imported by boot when its route is first shown
 *   assets/js/dist/app/chunks/<name>-<hash>.js   code two or more of them share (free source only)
 *   assets/js/dist/app/manifest.json             { boot, screens: { route: file }, gzip: { shell, screens } }: the
 *                                                free files only, all PHP reads to find them
 *   <add-on>/app/dist/<route>-<hash>.js          an add-on screen's chunk; it imports the shared chunks above by
 *                                                relative address inside the plugin
 *   <add-on>/app/dist/manifest.json              { screens: { route: file }, gzip: { screens } } for that module
 *
 * Nothing free imports an add-on file (boot imports a screen by the address PHP gives it), so the free zip, which has no
 * add-on folder, is complete. The build fails (exit code 1, nothing written) when the shell (boot
 * and everything it imports, the kit with it) passes 60 KB gzip, when a screen's own chunks pass 25 KB gzip, when a
 * file under assets/js/dist/app/ has an input from outside assets/js/src/app/, or when an add-on chunk has an input
 * from outside its own module's app/ folder and the free source. --check builds in memory, writes nothing, and
 * reports the sizes.
 */
import * as esbuild from 'esbuild';
import fs from 'node:fs';
import path from 'node:path';
import zlib from 'node:zlib';
import crypto from 'node:crypto';
import { fileURLToPath, pathToFileURL } from 'node:url';

const __dirname = path.dirname( fileURLToPath( import.meta.url ) );
export const ROOT = path.resolve( __dirname, '../..' );
export const SRC = 'assets/js/src/app';
export const OUT = 'assets/js/dist/app';
export const PRO = 'src/pro';
export const BUDGET = { shell: 60 * 1024, screen: 25 * 1024 };

/** An add-on chunk's output path: <add-on>/app/dist/<route>-<hash>.js. */
const PAID_OUT =
	/^src\/pro\/([a-z0-9_-]+)\/app\/dist\/([a-z0-9_-]+)-[A-Z0-9]+\.js$/i;

/**
 * The folders in a folder, by name in code-unit order. The order of esbuild's entry points decides how it splits and
 * names the shared chunks, and readdir order is the file system's (NTFS sorts names without case, ext4 hashes them),
 * so an unsorted list built different chunks on Linux than on Windows from the same commit.
 *
 * @param {string} dir A folder.
 * @return {string[]} Folder names.
 */
export function folderNames( dir ) {
	return fs.existsSync( dir )
		? fs
				.readdirSync( dir, { withFileTypes: true } )
				.filter( ( item ) => item.isDirectory() )
				.map( ( item ) => item.name )
				.sort( ( a, b ) => ( a < b ? -1 : Number( a > b ) ) )
		: [];
}

/**
 * The screen folders under a folder: name => its index.js, in name order.
 *
 * @param {string} dir A screens/ folder.
 * @return {Object} Folder name => file.
 */
function screenFolders( dir ) {
	const out = {};
	folderNames( dir )
		.filter( ( name ) =>
			fs.existsSync( path.join( dir, name, 'index.js' ) )
		)
		.forEach( ( name ) => {
			out[ name ] = path.join( dir, name, 'index.js' );
		} );
	return out;
}

/**
 * The free entry points: boot, and each screen's index.js.
 *
 * @param {string} root Plugin folder.
 * @return {Object} Output name from assets/js/dist/app/ (without extension) => source file.
 */
export function entries( root = ROOT ) {
	const out = { boot: path.join( root, SRC, 'boot.js' ) };
	const screens = screenFolders( path.join( root, SRC, 'screens' ) );
	Object.keys( screens ).forEach( ( name ) => {
		out[ 'screens/' + name ] = screens[ name ];
	} );
	return out;
}

/**
 * The add-ons' screens, for the modules whose folder is there.
 *
 * @param {string} root Plugin folder.
 * @return {Object} Output name from the plugin folder => source file.
 */
export function paidEntries( root = ROOT ) {
	const out = {};
	const pro = path.join( root, PRO );
	if ( ! fs.existsSync( pro ) ) {
		return out;
	}
	folderNames( pro ).forEach( ( module ) => {
		const app = path.join( pro, module, 'app' );
		const screens = screenFolders( path.join( app, 'screens' ) );
		Object.keys( screens ).forEach( ( route ) => {
			out[ [ PRO, module, 'app/dist', route ].join( '/' ) ] =
				screens[ route ];
		} );
	} );
	return out;
}

/**
 * Inputs that come from outside the app's source folder (a file of an add-on, a package).
 *
 * @param {string[]} inputs Input paths, relative to the plugin folder.
 * @param {string[]} also   Other folders allowed (an add-on's app/ folder for its own chunk).
 * @return {string[]} The ones that may not be there.
 */
export function foreignInputs( inputs, also = [] ) {
	return inputs
		.map( ( file ) => file.split( path.sep ).join( '/' ) )
		.filter(
			( file ) =>
				! [ SRC, ...also ].some( ( dir ) =>
					file.startsWith( dir + '/' )
				)
		);
}

/**
 * Every output a file loads before it runs (its static imports, followed through).
 *
 * @param {Object} outputs The metafile's outputs.
 * @param {string} file    An output path.
 * @param {Set}    seen    Files already counted.
 * @return {Set<string>} The file and what it loads.
 */
function closure( outputs, file, seen = new Set() ) {
	if ( seen.has( file ) || ! outputs[ file ] ) {
		return seen;
	}
	seen.add( file );
	outputs[ file ].imports
		.filter( ( imp ) => 'import-statement' === imp.kind )
		.forEach( ( imp ) => closure( outputs, imp.path, seen ) );
	return seen;
}

/**
 * The folders an output may take its inputs from, besides the free source: none for a file of the free build, the
 * module's own app/ folder for an add-on chunk, null for an output that belongs to neither.
 *
 * @param {string} name An output path, with forward slashes.
 * @return {string[]|null} Folders.
 */
function allowedInputs( name ) {
	if ( name.startsWith( OUT + '/' ) ) {
		return [];
	}
	const paid = name.match( PAID_OUT );
	return paid ? [ PRO + '/' + paid[ 1 ] + '/app' ] : null;
}

/**
 * The outputs made of something they may not hold.
 *
 * @param {Object} outputs The metafile's outputs.
 * @return {string[]} Problems.
 */
function inputProblems( outputs ) {
	const problems = [];
	Object.keys( outputs )
		.filter( ( file ) => file.endsWith( '.js' ) )
		.forEach( ( file ) => {
			const name = file.split( path.sep ).join( '/' );
			const allowed = allowedInputs( name );
			const foreign = foreignInputs(
				Object.keys( outputs[ file ].inputs || {} ),
				allowed || []
			);
			if ( null === allowed ) {
				problems.push( 'An output outside the app folders: ' + name );
			} else if ( foreign.length ) {
				problems.push(
					'Inputs from outside ' +
						[ SRC, ...allowed ].join( '/ and ' ) +
						'/ in ' +
						name +
						': ' +
						foreign.join( ', ' )
				);
			}
		} );
	return problems;
}

/**
 * The manifests and the sizes, from esbuild's result.
 *
 * @param {Object} metafile esbuild's metafile.
 * @param {Map}    bytes    Output path => its contents.
 * @return {Object} { manifest, modules: { module: its manifest }, problems }.
 */
export function layout( metafile, bytes ) {
	const outputs = metafile.outputs;
	const slash = ( file ) => file.split( path.sep ).join( '/' );
	const rel = ( file ) => path.posix.relative( OUT, slash( file ) );
	const gz = ( file ) =>
		zlib.gzipSync( bytes.get( file ) || Buffer.alloc( 0 ), { level: 9 } )
			.length;
	const entryFiles = Object.keys( outputs ).filter(
		( file ) => outputs[ file ].entryPoint && file.endsWith( '.js' )
	);
	const boot = entryFiles.find( ( file ) =>
		rel( file ).startsWith( 'boot-' )
	);
	const shell = closure( outputs, boot );
	const manifest = {
		boot: rel( boot ),
		screens: {},
		gzip: { shell: 0, screens: {} },
	};
	const modules = {};
	shell.forEach( ( file ) => {
		manifest.gzip.shell += gz( file );
	} );
	const problems = [];
	if ( manifest.gzip.shell > BUDGET.shell ) {
		problems.push(
			`The shell is ${ manifest.gzip.shell } bytes gzip, over its ${ BUDGET.shell }.`
		);
	}
	const add = ( into, route, file ) => {
		let size = 0;
		closure( outputs, file ).forEach( ( part ) => {
			size += shell.has( part ) ? 0 : gz( part );
		} );
		into.gzip.screens[ route ] = size;
		if ( size > BUDGET.screen ) {
			problems.push(
				`Screen ${ route } is ${ size } bytes gzip, over its ${ BUDGET.screen }.`
			);
		}
	};
	entryFiles.forEach( ( file ) => {
		const paid = slash( file ).match( PAID_OUT );
		if ( paid ) {
			modules[ paid[ 1 ] ] = modules[ paid[ 1 ] ] || {
				screens: {},
				gzip: { screens: {} },
			};
			modules[ paid[ 1 ] ].screens[ paid[ 2 ] ] = path.posix.basename(
				slash( file )
			);
			add( modules[ paid[ 1 ] ], paid[ 2 ], file );
		} else if ( rel( file ).startsWith( 'screens/' ) ) {
			const route = rel( file )
				.replace( /^screens\//, '' )
				.replace( /-[A-Z0-9]+\.js$/i, '' );
			manifest.screens[ route ] = rel( file );
			add( manifest, route, file );
		}
	} );
	return {
		manifest,
		modules,
		problems: problems.concat( inputProblems( outputs ) ),
	};
}

/**
 * Builds in memory.
 *
 * @param {string} root Plugin folder.
 * @return {Promise<Object>} { manifest, modules, problems, files: Map of output path => bytes }.
 */
export async function build( root = ROOT ) {
	const free = entries( root );
	const entryPoints = {};
	Object.keys( free ).forEach( ( name ) => {
		entryPoints[ OUT + '/' + name ] = free[ name ];
	} );
	Object.assign( entryPoints, paidEntries( root ) );
	const result = await esbuild.build( {
		absWorkingDir: root,
		entryPoints,
		outdir: '.',
		bundle: true,
		splitting: true,
		format: 'esm',
		target: [ 'es2020' ],
		minify: true,
		legalComments: 'none',
		entryNames: '[dir]/[name]-[hash]',
		chunkNames: OUT + '/chunks/[name]-[hash]',
		metafile: true,
		write: false,
		logLevel: 'silent',
	} );
	const files = new Map();
	result.outputFiles.forEach( ( file ) => {
		files.set(
			path.relative( root, file.path ).split( path.sep ).join( '/' ),
			Buffer.from( file.contents )
		);
	} );
	const laid = layout( result.metafile, files );
	// One id for the whole build, in the free manifest and in every add-on's: PHP offers an add-on screen only
	// when the two match (mankai_app_module_chunk()), so a module folder from another build is never mixed in.
	const id = buildId( files );
	laid.manifest.build = id;
	// What the getting-ready step ends with (assets/js/src/app/shell/prepare.js): a file only that step fetches, named by
	// the build, so the browser's HTTP cache can say whether this build has been prepared. And the chunks screens share,
	// which the step fetches beside the screens (nothing else lists them).
	const ready = 'ready-' + id + '.js';
	files.set(
		OUT + '/' + ready,
		Buffer.from(
			'/* Mankai app build ' + id + ' */' + String.fromCharCode( 10 )
		)
	);
	laid.manifest.ready = ready;
	laid.manifest.chunks = [ ...files.keys() ]
		.filter( ( file ) => file.startsWith( OUT + '/chunks/' ) )
		.map( ( file ) => file.slice( OUT.length + 1 ) )
		.sort();
	Object.values( laid.modules ).forEach( ( module ) => {
		module.build = id;
	} );
	return Object.assign( laid, { files } );
}

/**
 * The build's id: a hash of every output's path and bytes.
 *
 * @param {Map} files Output path => bytes.
 * @return {string} 16 hex characters.
 */
export function buildId( files ) {
	const hash = crypto.createHash( 'sha256' );
	[ ...files.keys() ].sort().forEach( ( file ) => {
		hash.update( file + '\0' );
		hash.update( files.get( file ) );
	} );
	return hash.digest( 'hex' ).slice( 0, 16 );
}

/**
 * What on disk differs from this build (the committed free and add-on dist folders must be this build's, together):
 * a file missing or different, a manifest different, or a file an earlier build left.
 *
 * @param {string} root     Plugin folder.
 * @param {Map}    files    Output path => bytes.
 * @param {Object} manifest The free manifest.
 * @param {Object} modules  Module => its manifest.
 * @return {string[]} Problems.
 */
export function staleness( root, files, manifest, modules ) {
	const want = outputsOf( files, manifest, modules );
	const problems = [];
	want.forEach( ( bytes, file ) => {
		const on = path.join( root, file );
		if (
			! fs.existsSync( on ) ||
			! Buffer.from( bytes ).equals( fs.readFileSync( on ) )
		) {
			problems.push(
				`${ file } is not this build's (run node assets/build/bundle-app.mjs).`
			);
		}
	} );
	const made = new Set(
		[ ...want.keys() ].map( ( file ) => path.join( root, file ) )
	);
	distDirs( root )
		.flatMap( filesUnder )
		.filter( ( file ) => ! made.has( file ) && /\.(js|json)$/.test( file ) )
		.forEach( ( file ) =>
			problems.push(
				`${ path.relative( root, file ) } is left from another build.`
			)
		);
	return problems;
}

/**
 * Every file under a folder.
 *
 * @param {string} dir Folder.
 * @return {string[]} Paths.
 */
function filesUnder( dir ) {
	return fs.existsSync( dir )
		? fs
				.readdirSync( dir, { withFileTypes: true } )
				.flatMap( ( item ) =>
					item.isDirectory()
						? filesUnder( path.join( dir, item.name ) )
						: [ path.join( dir, item.name ) ]
				)
		: [];
}

/**
 * Every file the build writes: the outputs and the manifests.
 *
 * @param {Map}    files    Output path => bytes.
 * @param {Object} manifest The free manifest.
 * @param {Object} modules  Module => its manifest.
 * @return {Map} Path => bytes or text.
 */
function outputsOf( files, manifest, modules ) {
	const out = new Map( files );
	out.set(
		OUT + '/manifest.json',
		JSON.stringify( manifest, null, '\t' ) + '\n'
	);
	Object.keys( modules ).forEach( ( module ) => {
		out.set(
			[ PRO, module, 'app/dist/manifest.json' ].join( '/' ),
			JSON.stringify( modules[ module ], null, '\t' ) + '\n'
		);
	} );
	return out;
}

/**
 * The folders the build writes: the free dist and each add-on's app/dist.
 *
 * @param {string} root Plugin folder.
 * @return {string[]} Folders.
 */
function distDirs( root ) {
	const pro = path.join( root, PRO );
	return [ path.join( root, OUT ) ].concat(
		fs.existsSync( pro )
			? fs
					.readdirSync( pro )
					.map( ( module ) =>
						path.join( pro, module, 'app', 'dist' )
					)
			: []
	);
}

/**
 * Writes the built files and the manifests, and removes the ones an earlier build left that this one did not make
 * (in assets/js/dist/app/ and in each add-on's app/dist/).
 *
 * @param {string} root     Plugin folder.
 * @param {Map}    files    Output path => bytes.
 * @param {Object} manifest The free manifest.
 * @param {Object} modules  Module => its manifest.
 */
export function write( root, files, manifest, modules ) {
	const out = outputsOf( files, manifest, modules );
	const made = new Set(
		[ ...out.keys() ].map( ( file ) => path.join( root, file ) )
	);
	distDirs( root )
		.flatMap( filesUnder )
		.filter( ( file ) => ! made.has( file ) && /\.(js|json)$/.test( file ) )
		.forEach( ( file ) => fs.unlinkSync( file ) );
	out.forEach( ( bytes, file ) => {
		fs.mkdirSync( path.dirname( path.join( root, file ) ), {
			recursive: true,
		} );
		fs.writeFileSync( path.join( root, file ), bytes );
	} );
}

/**
 * The command.
 */
async function main() {
	const check = process.argv.includes( '--check' );
	const { manifest, modules, problems, files } = await build();
	console.log(
		`shell (boot + shell + kit): ${ manifest.gzip.shell } bytes gzip (budget ${ BUDGET.shell })`
	);
	const report = ( prefix, from ) =>
		Object.keys( from.screens ).forEach( ( route ) => {
			console.log(
				`${ prefix }${ route }: ${ from.gzip.screens[ route ] } bytes gzip (budget ${ BUDGET.screen })`
			);
		} );
	report( 'screen ', manifest );
	Object.keys( modules ).forEach( ( module ) =>
		report( `screen ${ module }/`, modules[ module ] )
	);
	// --check also fails when the committed free or add-on dist is not this build: both come from one build and are
	// committed together (the integrator rebuilds and commits them at each merge).
	const stale = check ? staleness( ROOT, files, manifest, modules ) : [];
	if ( problems.length || stale.length ) {
		problems
			.concat( stale )
			.forEach( ( problem ) => console.error( problem ) );
		process.exit( 1 );
	}
	if ( ! check ) {
		write( ROOT, files, manifest, modules );
		console.log(
			`Wrote ${ files.size } files and ${
				1 + Object.keys( modules ).length
			} manifest(s).`
		);
	}
}

if (
	process.argv[ 1 ] &&
	import.meta.url === pathToFileURL( path.resolve( process.argv[ 1 ] ) ).href
) {
	main().catch( ( error ) => {
		console.error( error );
		process.exit( 1 );
	} );
}
