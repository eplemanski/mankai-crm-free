/**
 * Bundle TipTap document editor into a single IIFE for WordPress enqueue.
 *
 * Usage: node assets/build/bundle-doc-tiptap.mjs
 */
import * as esbuild from 'esbuild';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname( fileURLToPath( import.meta.url ) );
const root = path.resolve( __dirname, '../..' );
const entry = path.join( root, 'assets/js/src/cp-doc-tiptap-editor.js' );
const outfile = path.join( root, 'assets/js/cp-doc-tiptap-editor.js' );

await esbuild.build( {
	entryPoints: [ entry ],
	bundle: true,
	format: 'iife',
	platform: 'browser',
	target: [ 'es2018' ],
	outfile,
	minify: true,
	sourcemap: false,
	legalComments: 'none',
	banner: {
		js: '/* TipTap document template editor — bundled for Mankai CRM. */',
	},
} );

console.log( 'Wrote', path.relative( root, outfile ) );
