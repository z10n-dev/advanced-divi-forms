<?php
/** Sign the exact CI-tested artifact. The secret is never a command argument. */
if ( 'cli' !== PHP_SAPI ) { exit( 1 ); }
// Bootstrap the guarded public key in this standalone CLI process.
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', dirname( __DIR__ ) . '/' ); }
require_once __DIR__ . '/../includes/release-key.php';

function adf_sign_fail( $reason ) {
	fwrite( STDERR, "Release blocked: $reason\n" );
	exit( 1 );
}

$tag  = $argv[1] ?? '';
$file = $argv[2] ?? '';
if ( ! extension_loaded( 'sodium' ) || ! class_exists( 'ZipArchive' ) ) {
	adf_sign_fail( 'PHP Sodium and ZIP are required.' );
}
if ( ! preg_match( '/^v([0-9]+\.[0-9]+\.[0-9]+)$/D', $tag, $version ) || 'advanced-divi-forms.zip' !== basename( $file ) || ! is_file( $file ) || filesize( $file ) > 16777216 ) {
	adf_sign_fail( 'Invalid release tag or archive.' );
}
$zip = new ZipArchive();
if ( true !== $zip->open( $file, ZipArchive::CHECKCONS ) ) {
	adf_sign_fail( 'Cannot open archive.' );
}
$header = $zip->getFromName( 'advanced-divi-forms/advanced-divi-forms.php', 8192 );
$pin    = $zip->getFromName( 'advanced-divi-forms/includes/release-key.php', 8192 );
$zip->close();
if ( ! $header || ! preg_match( '/^\s*\*\s*Version:\s*([0-9]+\.[0-9]+\.[0-9]+)\s*$/m', $header, $match ) || $match[1] !== $version[1] || file_get_contents( __DIR__ . '/../includes/release-key.php' ) !== $pin ) {
	adf_sign_fail( 'Archive version or pinned key does not match the checkout.' );
}
$seed = getenv( 'ADF_RELEASE_SIGNING_SEED' );
if ( ! is_string( $seed ) || ! preg_match( '/^[0-9a-fA-F]{64}$/D', $seed ) ) {
	adf_sign_fail( 'Missing or invalid signing secret.' );
}
$keys = sodium_crypto_sign_seed_keypair( hex2bin( $seed ) );
sodium_memzero( $seed );
$public = hex2bin( ADF_RELEASE_PUBLIC_KEY );
if ( sodium_crypto_sign_publickey( $keys ) !== $public ) {
	adf_sign_fail( 'Signing key does not match the pinned public key.' );
}
$digest = hash_file( 'sha256', $file );
if ( ! $digest ) { adf_sign_fail( 'Cannot hash ZIP.' ); }
$message = "advanced-divi-forms.zip\n{$tag}\n{$digest}\n";
$signature = sodium_crypto_sign_detached( $message, sodium_crypto_sign_secretkey( $keys ) );
sodium_memzero( $keys );
if ( ! sodium_crypto_sign_verify_detached( $signature, $message, $public ) || 64 !== file_put_contents( $file . '.sig', $signature, LOCK_EX ) || $signature !== file_get_contents( $file . '.sig' ) ) {
	adf_sign_fail( 'Cannot produce a verified detached signature.' );
}
echo "Signed $tag, SHA-256: $digest\n";
