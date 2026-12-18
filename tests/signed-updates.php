<?php
/** Test native WordPress update interception offline with disposable signing keys. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { exit( 1 ); }
require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
function adf_signed_expect( $ok, $why ) {
	if ( ! $ok ) { throw new RuntimeException( $why ); }
}
adf_signed_expect( false !== has_filter( 'upgrader_pre_download', 'adf_verify_update_download' ), 'Signature enforcement must be installed.' );
$upgrader = new WP_Upgrader();
$target = array( 'plugin' => plugin_basename( ADF_PLUGIN_FILE ) );
$url = 'https://github.com/z10n-dev/advanced-divi-forms/releases/download/v9.0.1/advanced-divi-forms.zip';
$pair = sodium_crypto_sign_keypair();
$key = sodium_crypto_sign_publickey( $pair );
$bytes = 'Test archive contents';
$signature = sodium_crypto_sign_detached( "advanced-divi-forms.zip\nv9.0.1\n" . hash( 'sha256', $bytes ) . "\n", sodium_crypto_sign_secretkey( $pair ) );
$body = $signature;
$temp = '';
$http = static function ( $pre, $args, $request ) use ( $url, &$body, &$bytes, &$temp ) {
	if ( $url === $request ) {
		$temp = $args['filename'];
		file_put_contents( $temp, $bytes );
	} elseif ( $url . '.sig' !== $request || false === $body ) {
		return new WP_Error( 'offline', 'Not found' );
	}
	return array( 'response' => array( 'code' => 200 ), 'body' => $body, 'headers' => array() );
};
add_filter( 'pre_http_request', $http, 10, 3 );
try {
	adf_signed_expect( false === apply_filters( 'upgrader_pre_download', false, $url, $upgrader, array( 'plugin' => 'other/example.php' ) ), 'Other plugins must pass through.' );
	adf_signed_expect( is_wp_error( $upgrader->download_package( 'https://example.org/other.zip', false, $target ) ), 'Unexpected URLs must fail.' );
	adf_signed_expect( is_wp_error( $upgrader->download_package( str_replace( 'v9.0.1', 'v0.0.1', $url ), false, $target ) ) && ! $temp, 'Reject older tags before download.' );
	adf_signed_expect( is_wp_error( apply_filters( 'upgrader_pre_download', '/unverified', $url, $upgrader, $target ) ), 'Unverified prior results must not be installed.' );
	$result = $upgrader->download_package( $url, false, $target );
	adf_signed_expect( is_wp_error( $result ) && ! $result->get_error_data( 'softfail-filename' ) && $temp && ! file_exists( $temp ), 'The pinned key must reject test signatures and clean up.' );
	$path = adf_download_signed_update( $url, $key );
	adf_signed_expect( is_string( $path ) && file_get_contents( $path ) === $bytes, 'Correct signature must pass.' );
	wp_delete_file( $path );
	foreach ( array( false, '', 'bad', $signature . '!', sodium_crypto_sign_detached( "advanced-divi-forms.zip\nv9.0.2\n" . hash( 'sha256', $bytes ) . "\n", sodium_crypto_sign_secretkey( $pair ) ) ) as $body ) {
		adf_signed_expect( is_wp_error( adf_download_signed_update( $url, $key ) ) && ! file_exists( $temp ), 'Missing, malformed or mismatched signatures must fail.' );
	}
	$body = $signature;
	$bytes .= '!';
	adf_signed_expect( is_wp_error( adf_download_signed_update( $url, $key ) ) && ! file_exists( $temp ), 'Changed packages must fail.' );
	WP_CLI::success( 'Signed updates: WordPress hook, valid signature, isolation, failure handling and cleanup passed.' );
} finally {
	remove_filter( 'pre_http_request', $http, 10 );
	if ( $temp && file_exists( $temp ) ) { wp_delete_file( $temp ); }
}
