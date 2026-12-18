<?php
/**
 * Opt-in retention. Deletion happens only for a period an administrator
 * explicitly configured; zero days means the feature is off.
 *
 * @package AdvancedDiviForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'adf_retention_cleanup', 'adf_run_retention_cleanup' );
add_action( 'admin_init', 'adf_sync_retention_schedule' );
register_deactivation_hook( ADF_PLUGIN_FILE, 'adf_unschedule_retention' );
add_filter( 'wp_privacy_personal_data_exporters', 'adf_register_privacy_exporter' );
add_filter( 'wp_privacy_personal_data_erasers', 'adf_register_privacy_eraser' );
add_action( 'admin_init', 'adf_suggest_privacy_policy_text' );

/**
 * Register the exporter without exposing unrelated records.
 *
 * @param array $exporters Existing exporters.
 * @return array
 */
function adf_register_privacy_exporter( $exporters ) {
	$exporters['advanced-divi-forms'] = array(
		'exporter_friendly_name' => __( 'Advanced Divi Forms submissions', 'advanced-divi-forms' ),
		'callback'               => 'adf_privacy_export_submissions',
	);
	return $exporters;
}

/**
 * Register the eraser for the same exact address rule as the exporter.
 *
 * @param array $erasers Existing erasers.
 * @return array
 */
function adf_register_privacy_eraser( $erasers ) {
	$erasers['advanced-divi-forms'] = array(
		'eraser_friendly_name' => __( 'Advanced Divi Forms submissions', 'advanced-divi-forms' ),
		'callback'             => 'adf_privacy_erase_submissions',
	);
	return $erasers;
}

/**
 * Resolve one submission's matching address, never guessing an ambiguous row.
 *
 * New receipts store the address already validated for the Divi email field.
 * Legacy receipts only count when exactly one email-like field carries exactly
 * one valid address; anything else stays unmatched instead of being assigned.
 *
 * @param int $submission_id Submission ID.
 * @return string Normalised address or an empty string when not unambiguous.
 */
function adf_submission_privacy_email( $submission_id ) {
	$stored = get_post_meta( $submission_id, '_adf_email', true );
	if ( is_string( $stored ) && '' !== $stored ) {
		return strtolower( $stored );
	}
	return adf_resolve_fields_email( (array) get_post_meta( $submission_id, '_adf_fields', true ) );
}

/**
 * Fetch one page of candidates, including receipts without an address snapshot.
 * Exports use a stable ID order. Erasure resumes after the last examined ID:
 * deleting rows shifts offsets, and failed deletions must not stall the scan.
 *
 * @param string $email  Requested address.
 * @param int    $page   One-based page number.
 * @param bool   $erase  Whether the caller removes matches.
 * @return array|WP_Error
 */
function adf_privacy_find_submissions( $email, $page = 1, $erase = false ) {
	global $wpdb;
	$email = strtolower( trim( $email ) );
	$page  = (int) $page;
	$error = new WP_Error( 'adf_privacy_scan', __( 'The privacy scan was interrupted. Restart the request from the first page.', 'advanced-divi-forms' ) );
	if ( ! is_email( $email ) || $page < 1 ) {
		return $error;
	}

	$limit  = 100;
	$after  = 0;
	$offset = $erase ? 0 : ( $page - 1 ) * $limit;
	$key    = 'adf_erase_' . wp_hash( get_current_user_id() . ':' . $email );
	if ( $erase && $page > 1 ) {
		$cursor = get_transient( $key );
		if ( ! is_array( $cursor ) || ( $cursor['page'] ?? null ) !== $page || empty( $cursor['after'] ) ) {
			return $error;
		}
		$after = (int) $cursor['after'];
	}

	// One extra ID distinguishes an exact page boundary from a pending page.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live keyset scan over changing privacy records.
	$ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT DISTINCT p.ID FROM {$wpdb->posts} p
			LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_adf_email'
			WHERE p.post_type = 'adf_submission' AND p.post_status IN ('private', 'trash')
			AND p.ID > %d AND (m.post_id IS NULL OR m.meta_value = %s)
			ORDER BY p.ID ASC LIMIT %d OFFSET %d",
			$after,
			$email,
			$limit + 1,
			$offset
		)
	);
	if ( $wpdb->last_error ) {
		return $error;
	}
	$more = count( $ids ) > $limit;
	if ( $more ) {
		array_pop( $ids );
	}
	$matched    = array();
	$manual     = 0;
	$unresolved = 0;
	if ( $ids ) {
		update_meta_cache( 'post', $ids );
	}
	foreach ( $ids as $id ) {
		$resolved = adf_submission_privacy_email( $id );
		if ( $resolved === $email ) {
			$form_id = wp_get_post_parent_id( $id );
			if ( ! $form_id || '1' === get_post_meta( $form_id, '_adf_manual_privacy_review', true ) ) {
				++$manual;
				continue;
			}
			$matched[] = (int) $id;
		} elseif ( '' === $resolved ) {
			foreach ( (array) get_post_meta( $id, '_adf_fields', true ) as $key_name => $value ) {
				if ( preg_match( '/(^|[_-])e-?mail([_-]|$)/i', (string) $key_name ) && is_scalar( $value ) && is_email( trim( (string) $value ) ) ) {
					++$unresolved;
					break;
				}
			}
		}
	}
	return array(
		'ids'        => $matched,
		'unresolved' => $unresolved,
		'manual'     => $manual,
		'more'       => $more,
		'after'      => (int) end( $ids ),
		'key'        => $key,
	);
}

/**
 * Export only records with an exact address match.
 *
 * @param string $email Requested address.
 * @param int    $page  One-based page number.
 * @return array|WP_Error
 */
function adf_privacy_export_submissions( $email, $page = 1 ) {
	$found = adf_privacy_find_submissions( $email, $page );
	if ( is_wp_error( $found ) ) {
		return $found;
	}
	$data = array();
	foreach ( $found['ids'] as $id ) {
		$post = get_post( $id );
		if ( ! $post || 'adf_submission' !== $post->post_type ) {
			continue;
		}
		$labels = adf_get_submission_labels( $id );
		$items  = array(
			array(
				'name'  => __( 'Received', 'advanced-divi-forms' ),
				'value' => get_the_date( 'Y-m-d H:i:s', $id ),
			),
		);
		foreach ( (array) get_post_meta( $id, '_adf_fields', true ) as $key => $value ) {
			$items[] = array(
				'name'  => $labels[ $key ] ?? (string) $key,
				'value' => adf_field_text( $value ),
			);
		}
		$data[] = array(
			'group_id'    => 'advanced-divi-forms',
			'group_label' => __( 'Advanced Divi Forms submissions', 'advanced-divi-forms' ),
			'item_id'     => 'adf-submission-' . $id,
			'data'        => $items,
		);
	}
	if ( $found['unresolved'] ) {
		$data[] = array(
			'group_id'    => 'advanced-divi-forms',
			'group_label' => __( 'Advanced Divi Forms submissions', 'advanced-divi-forms' ),
			'item_id'     => 'adf-submission-notice',
			'data'        => array(
				array(
					'name'  => __( 'Note', 'advanced-divi-forms' ),
					'value' => __( 'Some older submissions could not be matched to a single email address and are not included. Ask the site administrator to review them manually.', 'advanced-divi-forms' ),
				),
			),
		);
	}
	if ( $found['manual'] ) {
		$data[] = array(
			'group_id'    => 'advanced-divi-forms',
			'group_label' => __( 'Advanced Divi Forms submissions', 'advanced-divi-forms' ),
			'item_id'     => 'adf-manual-review',
			'data'        => array(
				array(
					'name'  => __( 'Note', 'advanced-divi-forms' ),
					'value' => __( 'Some answers require a separate identity check. Contact the site administrator for manual review.', 'advanced-divi-forms' ),
				),
			),
		);
	}
	return array(
		'data' => $data,
		'done' => ! $found['more'],
	);
}

/**
 * Erase exact matches unless the form requires manual review.
 *
 * @param string $email Requested address.
 * @param int    $page  One-based page number.
 * @return array|WP_Error
 */
function adf_privacy_erase_submissions( $email, $page = 1 ) {
	$found = adf_privacy_find_submissions( $email, $page, true );
	if ( is_wp_error( $found ) ) {
		return $found;
	}
	$removed  = 0;
	$retained = 0;
	foreach ( $found['ids'] as $id ) {
		$post = get_post( $id );
		if ( $post && 'adf_submission' === $post->post_type && wp_delete_post( $id, true ) ) {
			++$removed;
		} else {
			++$retained;
		}
	}
	if ( $found['more'] ) {
		$cursor = array(
			'page'  => (int) $page + 1,
			'after' => $found['after'],
		);
		if ( ! set_transient( $found['key'], $cursor, HOUR_IN_SECONDS ) && get_transient( $found['key'] ) !== $cursor ) {
			return new WP_Error( 'adf_privacy_scan', __( 'The privacy scan was interrupted. Restart the request from the first page.', 'advanced-divi-forms' ) );
		}
	} else {
		delete_transient( $found['key'] );
	}
	$messages = array();
	if ( $found['unresolved'] ) {
		$messages[] = __( 'Older submissions without an unambiguous email match were retained for manual review.', 'advanced-divi-forms' );
	}
	if ( $found['manual'] ) {
		$messages[] = __( 'Answers requiring manual review were retained. Verify the requester’s connection to each submission before acting.', 'advanced-divi-forms' );
	}
	if ( $retained ) {
		$messages[] = __( 'Some matched submissions could not be deleted and must be reviewed manually.', 'advanced-divi-forms' );
	}
	return array(
		'items_removed'  => $removed,
		'items_retained' => $retained + $found['manual'],
		'messages'       => $messages,
		'done'           => ! $found['more'],
	);
}

/**
 * Offer suggested privacy-policy text; it is not legal advice.
 *
 * @return void
 */
function adf_suggest_privacy_policy_text() {
	if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
		return;
	}
	wp_add_privacy_policy_content(
		'Advanced Divi Forms',
		'<p>' . esc_html__( 'When answer storage is enabled, submitted fields, available labels, read status and internal notes are stored privately. The plugin does not collect IP addresses or browser details. Optional automatic deletion is off by default. Privacy requests use exact email matches, not proof of who submitted the form. Ambiguous records and answers from forms set to manual review are excluded from automated privacy exports and erasures.', 'advanced-divi-forms' ) . '</p>'
	);
}


/**
 * Configured retention period in days; 0 disables deletion entirely.
 *
 * @return int
 */
function adf_retention_days() {
	$raw  = get_option( 'adf_retention_days', 0 );
	$days = is_numeric( $raw ) ? (int) $raw : 0;
	// An invalid stored value means OFF. Never turn a corrupt/negative period
	// into a shorter deletion window nobody explicitly configured.
	return ( $days >= 1 && $days <= 3650 ) ? $days : 0;
}

/**
 * Whether an administrator has deliberately enabled automatic deletion.
 *
 * @return bool
 */
function adf_retention_enabled() {
	return adf_retention_days() > 0;
}

/**
 * Validate and persist an explicitly configured period, then reschedule.
 *
 * @param array $settings Raw settings with enabled and days keys.
 * @return true|WP_Error
 */
function adf_save_retention_settings( array $settings ) {
	if ( ! current_user_can( 'manage_options' ) ) {
		return new WP_Error( 'adf_privacy_forbidden', __( 'You are not allowed to change retention settings.', 'advanced-divi-forms' ) );
	}
	$enabled = ! empty( $settings['enabled'] );
	$days    = isset( $settings['days'] ) && is_scalar( $settings['days'] ) ? absint( $settings['days'] ) : 0;
	if ( $enabled && ( $days < 1 || $days > 3650 ) ) {
		return new WP_Error( 'adf_retention_invalid', __( 'Choose a retention period between 1 and 3650 days before enabling automatic deletion.', 'advanced-divi-forms' ) );
	}
	$days = $enabled ? $days : 0;
	update_option( 'adf_retention_days', $days, false );
	adf_sync_retention_schedule();
	return true;
}


/**
 * Remove the scheduled deletion when the plugin is deactivated.
 *
 * @return void
 */
function adf_unschedule_retention() {
	$next = wp_next_scheduled( 'adf_retention_cleanup' );
	if ( $next ) {
		wp_unschedule_event( $next, 'adf_retention_cleanup' );
	}
}

/**
 * Schedule exactly one daily cleanup only while retention is enabled.
 *
 * @return void
 */
function adf_sync_retention_schedule() {
	$next = wp_next_scheduled( 'adf_retention_cleanup' );
	if ( adf_retention_enabled() && ! $next ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'adf_retention_cleanup' );
	} elseif ( ! adf_retention_enabled() && $next ) {
		wp_unschedule_event( $next, 'adf_retention_cleanup' );
	}
}

/**
 * Delete only submissions past the configured period, in bounded batches.
 *
 * Forms, templates and every other post type are never touched. Without an
 * explicit positive period this is a no-op, so upgrades delete nothing.
 *
 * @return int Number of removed submissions.
 */
function adf_run_retention_cleanup() {
	$days = adf_retention_days();
	if ( $days < 1 ) {
		return 0;
	}
	$cutoff  = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
	$ids     = get_posts(
		array(
			'post_type'        => 'adf_submission',
			'post_status'      => array( 'private', 'trash' ),
			'posts_per_page'   => 200, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- Bounded daily deletion batch.
			'fields'           => 'ids',
			'orderby'          => 'ID',
			'order'            => 'ASC',
			'date_query'       => array(
				array(
					'column'    => 'post_date_gmt',
					'before'    => $cutoff,
					'inclusive' => true,
				),
			),
			'no_found_rows'    => true,
			'suppress_filters' => false,
			'cache_results'    => false, // Never reuse filtered IDs for a deletion batch.
		)
	);
	$removed = 0;
	// Filters may change the result set. Recheck the policy before deleting.
	foreach ( array_slice( $ids, 0, 200 ) as $id ) {
		if ( ! is_numeric( $id ) || (int) $id < 1 ) {
			continue;
		}
		$post = get_post( (int) $id );
		if ( ! $post || 'adf_submission' !== $post->post_type || ! in_array( $post->post_status, array( 'private', 'trash' ), true )
			|| ! $post->post_date_gmt || '0000-00-00 00:00:00' === $post->post_date_gmt
			|| $post->post_date_gmt > $cutoff ) {
			continue;
		}
		if ( wp_delete_post( $post->ID, true ) ) {
			++$removed;
		}
	}
	update_option(
		'adf_retention_last_run',
		array(
			'time'    => time(),
			'removed' => $removed,
			'days'    => $days,
		),
		false
	);
	return $removed;
}
