<?php
/** ADF-001. Disposable single-site test database only. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { exit( 1 ); }
function adf_page_check( $ok, $message ) {
	if ( ! $ok ) { throw new RuntimeException( $message ); }
}
$address = 'pages-' . wp_generate_uuid4() . '@example.org';
$created = array();
$original = get_current_user_id();
wp_set_current_user( get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0]->ID );
try {
	$form = adf_register_form( wp_generate_uuid4(), 'Pagination' );
	$created[] = $form;
	$other = adf_store_submission( $form, array( 'email' => 'other@example.org' ) );
	$created[] = $other;
	$ids = array();
	for ( $i = 1; $i <= 1001; ++$i ) {
		$id = adf_store_submission( $form, array( 'email' => $address ) );
		adf_page_check( is_int( $id ), 'Fixture creation failed' );
		$created[] = $id;
		$ids[] = $id;
		if ( 2 === $i ) { wp_update_post( array( 'ID' => $id, 'post_status' => 'trash' ) ); }
		if ( $i < 999 ) { continue; }
		$actual = array();
		$page = 0;
		do {
			$result = adf_privacy_export_submissions( $address, ++$page );
			adf_page_check( ! is_wp_error( $result ) && $page < 100, 'Export must finish' );
			foreach ( $result['data'] as $row ) {
				if ( 'adf-submission-notice' !== $row['item_id'] ) { $actual[] = (int) substr( $row['item_id'], strlen( 'adf-submission-' ) ); }
			}
		} while ( ! $result['done'] );
		sort( $actual );
		adf_page_check( $actual === $ids, 'Expected ' . $i . ' unique matching answers, got ' . count( $actual ) );
	}
	$removed = 0;
	$page = 0;
	do {
		$result = adf_privacy_erase_submissions( $address, ++$page );
		adf_page_check( ! is_wp_error( $result ) && $page < 100, 'Erasure must finish' );
		$removed += $result['items_removed'];
	} while ( ! $result['done'] );
	adf_page_check( 1001 === $removed && ! array_filter( $ids, 'get_post' ) && get_post( $other ), 'Incomplete or unscoped erase' );
	// Leave an undeletable first match and an ambiguous record before the last match.
	$blocked = adf_store_submission( $form, array( 'email' => $address ) );
	$created[] = $blocked;
	$mixed = adf_store_submission( $form, array( 'email' => $address, 'e-mail' => 'other@example.org' ) );
	$created[] = $mixed;
	delete_post_meta( $mixed, '_adf_email' );
	for ( $i = 0; $i < 100; ++$i ) {
		$last = adf_store_submission( $form, array( 'email' => $address ) );
		$created[] = $last;
		delete_post_meta( $last, '_adf_email' );
	}
	$fail = static function ( $value, $post ) use ( $blocked ) {
		return $post->ID === $blocked ? false : $value;
	};
	add_filter( 'pre_delete_post', $fail, 10, 2 );
	try {
		$first = adf_privacy_erase_submissions( $address, 1 );
		adf_page_check( ! $first['done'] && 1 === $first['items_retained'] && $first['messages'], 'Failure must be reported without stopping early' );
		adf_page_check( is_wp_error( adf_privacy_erase_submissions( $address, 3 ) ), 'A skipped page must not silently finish' );
		$next = adf_privacy_erase_submissions( $address, 2 );
		adf_page_check( $next['done'] && 100 === $first['items_removed'] + $next['items_removed'] && ! $next['items_retained'], 'Failed ID must not block or repeat on the next page' );
		adf_page_check( ! get_post( $last ) && get_post( $mixed ) && get_post( $blocked ) && get_post( $other ), 'Legacy matching or failure isolation failed' );
		adf_page_check( is_wp_error( adf_privacy_erase_submissions( $address, 2 ) ), 'Missing progress must require restart' );
	} finally {
		remove_filter( 'pre_delete_post', $fail, 10 );
	}
	WP_CLI::success( 'Privacy pagination: 999/1000/1001 exports, 1001 deletions, trash, legacy, unrelated records, cursor and failure handling passed.' );
} finally {
	foreach ( array_reverse( $created ) as $id ) { if ( is_int( $id ) && get_post( $id ) ) { wp_delete_post( $id, true ); } }
	wp_set_current_user( $original );
}
