<?php
/**
 * Verify the exact package before WordPress unpacks it.
 *
 * @package AdvancedDiviForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/release-key.php';
add_filter( 'upgrader_pre_download', 'adf_verify_update_download', PHP_INT_MAX, 4 );

/**
 * Single and bulk updates both include the plugin basename. Do not intercept
 * other plugins, or accept an unverified path supplied by another downloader.
 *
 * @param mixed  $reply      Previous filter result.
 * @param string $package    Download URL.
 * @param object $upgrader   WordPress upgrader.
 * @param array  $hook_extra Upgrade context.
 * @return mixed
 */
function adf_verify_update_download( $reply, $package, $upgrader, $hook_extra ) {
	if ( plugin_basename( ADF_PLUGIN_FILE ) !== ( $hook_extra['plugin'] ?? '' ) ) {
		return $reply;
	}
	if ( false !== $reply ) {
		return adf_signature_error();
	}
	return adf_download_signed_update( $package, hex2bin( ADF_RELEASE_PUBLIC_KEY ) );
}

/**
 * Never supply WordPress with a signature soft-failure filename.
 *
 * @return WP_Error
 */
function adf_signature_error() {
	return new WP_Error( 'adf_signature_failed', __( 'Update blocked: the release signature could not be verified. Check the release files and PHP Sodium support.', 'advanced-divi-forms' ) );
}

/**
 * Authenticate a version-bound SHA-256 digest using the trusted Ed25519 key.
 * The signature is exactly 64 raw bytes; no keys are fetched over the network.
 *
 * @param string $package    Expected GitHub release asset URL.
 * @param string $public_key Trusted binary public key.
 * @return string|WP_Error Local verified archive, owned by the upgrader on success.
 */
function adf_download_signed_update( $package, $public_key ) {
	$pattern = '~^https://github\.com/z10n-dev/advanced-divi-forms/releases/download/(v?([0-9]+\.[0-9]+\.[0-9]+))/advanced-divi-forms\.zip$~D';
	if ( ! is_string( $package ) || ! preg_match( $pattern, $package, $tag ) || ! version_compare( $tag[2], ADF_PLUGIN_VERSION, '>' )
		|| ! function_exists( 'sodium_crypto_sign_verify_detached' ) || ! is_string( $public_key ) || 32 !== strlen( $public_key ) ) {
		return adf_signature_error();
	}
	$response  = wp_safe_remote_get(
		$package . '.sig',
		array(
			'timeout'             => 20,
			'limit_response_size' => 65,
		)
	);
	$signature = wp_remote_retrieve_body( $response );
	if ( 200 !== wp_remote_retrieve_response_code( $response ) || 64 !== strlen( $signature ) ) {
		return adf_signature_error();
	}
	$file = wp_tempnam( 'advanced-divi-forms.zip' );
	if ( ! $file ) {
		return adf_signature_error();
	}
	$verified = false;
	try {
		$response = wp_safe_remote_get(
			$package,
			array(
				'timeout'             => 120,
				'stream'              => true,
				'filename'            => $file,
				'limit_response_size' => 16 * MB_IN_BYTES + 1,
			)
		);
		clearstatcache( true, $file );
		if ( 200 !== wp_remote_retrieve_response_code( $response ) || ! is_file( $file ) || ! filesize( $file ) || filesize( $file ) > 16 * MB_IN_BYTES ) {
			return adf_signature_error();
		}
		$digest = hash_file( 'sha256', $file );
		if ( ! $digest ) {
			return adf_signature_error();
		}
		$message  = "advanced-divi-forms.zip\n{$tag[1]}\n{$digest}\n";
		$verified = sodium_crypto_sign_verify_detached( $signature, $message, $public_key );
		return $verified ? $file : adf_signature_error();
	} catch ( Throwable $exception ) {
		return adf_signature_error();
	} finally {
		if ( ! $verified && file_exists( $file ) ) {
			wp_delete_file( $file );
		}
	}
}
