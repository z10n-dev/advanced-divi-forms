<?php
/** Run the release CLI against a throwaway key and archive, never the real seed. */
if ( 'cli' !== PHP_SAPI ) { exit( 1 ); }
// Bootstrap the guarded public key in this standalone CLI process.
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', dirname( __DIR__ ) . '/' ); }
require_once __DIR__ . '/../includes/release-key.php';
$dir = sys_get_temp_dir() . '/adf-sign-' . bin2hex( random_bytes( 10 ) );
mkdir( $dir, 0700 );
mkdir( $dir . '/scripts' );
mkdir( $dir . '/includes' );
$archive = $dir . '/advanced-divi-forms.zip';
$script = $dir . '/scripts/sign-release.php';
$pin = $dir . '/includes/release-key.php';
$seed = random_bytes( 32 );
$public = sodium_crypto_sign_publickey( sodium_crypto_sign_seed_keypair( $seed ) );
$run = static function ( $tag, $secret, $expect ) use ( $script, $archive ) {
	$p = proc_open( array( PHP_BINARY, $script, $tag, $archive ), array( 1 => array( 'pipe', 'w' ), 2 => array( 'redirect', 1 ) ), $pipes, null, array( 'ADF_RELEASE_SIGNING_SEED' => $secret ) );
	$output = stream_get_contents( $pipes[1] );
	fclose( $pipes[1] );
	if ( ( 0 === proc_close( $p ) ) !== $expect || ( $secret && str_contains( $output, $secret ) ) || file_exists( $archive . '.sig' ) !== $expect ) {
		throw new RuntimeException( 'Unexpected release signer result.' );
	}
};
try {
	if ( ! is_file( __DIR__ . '/../scripts/sign-release.php' ) || ! copy( __DIR__ . '/../scripts/sign-release.php', $script ) ) { throw new RuntimeException( 'Missing release signer.' ); }
	$contents = str_replace( ADF_RELEASE_PUBLIC_KEY, bin2hex( $public ), file_get_contents( __DIR__ . '/../includes/release-key.php' ) );
	file_put_contents( $pin, $contents );
	$zip = new ZipArchive();
	$zip->open( $archive, ZipArchive::CREATE );
	$zip->addFromString( 'advanced-divi-forms/advanced-divi-forms.php', "<?php\n/**\n * Version: 9.0.1\n */\n" );
	$zip->addFromString( 'advanced-divi-forms/includes/release-key.php', $contents );
	$zip->close();
	$run( 'v9.0.1', '', false );
	$run( 'v9.0.1', bin2hex( random_bytes( 32 ) ), false );
	$run( 'v9.0.2', bin2hex( $seed ), false );
	$run( 'v9.0.1', bin2hex( $seed ), true );
	$message = "advanced-divi-forms.zip\nv9.0.1\n" . hash_file( 'sha256', $archive ) . "\n";
	if ( ! sodium_crypto_sign_verify_detached( file_get_contents( $archive . '.sig' ), $message, $public ) ) { throw new RuntimeException( 'Invalid signature.' ); }
	echo "Release signing tests passed.\n";
} finally {
	foreach ( array( $archive . '.sig', $archive, $script, $pin ) as $f ) { if ( file_exists( $f ) ) { unlink( $f ); } }
	rmdir( $dir . '/scripts' ); rmdir( $dir . '/includes' ); rmdir( $dir );
}
