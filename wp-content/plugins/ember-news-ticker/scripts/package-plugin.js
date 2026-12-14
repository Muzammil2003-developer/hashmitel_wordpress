/** Package runtime files and readable sources into an installable WordPress ZIP. */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { createRequire } = require( 'node:module' );
const { name, version } = require( '../package.json' );

const root = fs.realpathSync( path.resolve( __dirname, '..' ) );
const localSite = path.resolve( root, '../../../../..' );
const releases = path.dirname( root ) === path.join( localSite, 'app', 'public', 'wp-content', 'plugins' )
	? path.join( localSite, 'releases' )
	: path.resolve( root, '../releases' );

function assertOutsidePlugin( destination ) {
	const relative = path.relative( root, destination );
	if ( ! path.isAbsolute( relative ) && relative.split( path.sep )[ 0 ] !== '..' ) {
		throw new Error( 'Release archives must be written outside the plugin directory.' );
	}
}

function packagePlugin( args ) {
	if ( args.length > 1 || ( args.length === 1 && ! args[ 0 ].toLowerCase().endsWith( '.zip' ) ) ) {
		throw new Error( 'Usage: npm run zip [-- /path/to/archive.zip]' );
	}

	const output = args.length ? path.resolve( args[ 0 ] ) : path.join( releases, `${ name }-${ version }.zip` );
	assertOutsidePlugin( output );

	const pluginHeader = fs.readFileSync( path.join( root, 'tickerpress.php' ), 'utf8' );
	const readme = fs.readFileSync( path.join( root, 'readme.txt' ), 'utf8' );
	const releaseVersions = [
		pluginHeader.match( /^\s*\*\s+Version:[ \t]*(\S+)/m )?.[ 1 ],
		pluginHeader.match( /define\(\s*'TICKERPRESS_VERSION',\s*'([^']+)'\s*\)/ )?.[ 1 ],
		readme.match( /^Stable tag:[ \t]*(\S+)/m )?.[ 1 ],
	];

	if ( releaseVersions.some( ( releaseVersion ) => releaseVersion !== version ) ) {
		throw new Error( 'Match the versions in package.json, tickerpress.php and the readme stable tag before packaging.' );
	}

	const scriptsRequire = createRequire( require.resolve( '@wordpress/scripts/package.json' ) );
	const AdmZip = scriptsRequire( 'adm-zip' );
	const packlist = scriptsRequire( 'npm-packlist' );
	const files = new Set( packlist.sync( { path: root } ).filter(
		( file ) => ! file.split( '/' ).some( ( segment ) => segment.startsWith( '.' ) )
	) );
	// npm-packlist excludes the lockfile even when the allow-list includes it.
	files.add( 'package-lock.json' );

	const requiredFiles = [
		'tickerpress.php',
		'uninstall.php',
		'readme.txt',
		'package.json',
		'package-lock.json',
		'scripts/package-plugin.js',
		'blocks/ticker/block.json',
		'libraries/action-scheduler/action-scheduler.php',
		'libraries/action-scheduler/vendor/autoload.php',
		'libraries/action-scheduler/license.txt',
		...[ 'dashboard', 'editor', 'index' ].flatMap( ( entry ) =>
			[ '.js', '.asset.php', '.css', '-rtl.css' ].map( ( suffix ) =>
				`assets/build/${ entry }${ suffix }`
			)
		),
		'assets/build/blocks/index.js',
		'assets/build/blocks/index.asset.php',
	];

	for ( const file of requiredFiles ) {
		if ( ! files.has( file ) || ! fs.existsSync( path.join( root, file ) ) ) {
			throw new Error( `Required release file is missing: ${ file }. Run npm run build and check the package.json allow-list.` );
		}
	}

	const archive = new AdmZip();
	for ( const file of [ ...files ].sort() ) {
		archive.addLocalFile( path.join( root, file ), path.posix.dirname( `${ name }/${ file }` ) );
	}

	const directory = path.dirname( output );
	fs.mkdirSync( directory, { recursive: true } );
	assertOutsidePlugin( fs.realpathSync( directory ) );
	const temporary = fs.mkdtempSync( path.join( directory, `.${ name }-` ) );
	try {
		const staged = path.join( temporary, 'release.zip' );
		fs.writeFileSync( staged, archive.toBuffer() );
		fs.renameSync( staged, output );
	} finally {
		fs.rmSync( temporary, { recursive: true, force: true } );
	}

	console.log( `Release archive: ${ output }` );
}

try {
	packagePlugin( process.argv.slice( 2 ) );
} catch ( error ) {
	console.error( `Could not create release ZIP. ${ error.message }` );
	process.exitCode = 1;
}
