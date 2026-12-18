<?php
/**
 * Administrator-only privacy settings. Submission capabilities deliberately do
 * not grant access to deletion policy or plugin settings.
 *
 * @package AdvancedDiviForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_menu', 'adf_register_privacy_menu' );
add_action( 'admin_post_adf_save_privacy', 'adf_save_privacy_request' );
add_action( 'admin_post_adf_set_privacy_review', 'adf_set_privacy_review' );

/**
 * Save an explicit per-form privacy decision, never treating missing input as off.
 *
 * @return void
 */
function adf_set_privacy_review() {
	if ( ! adf_can_manage_plugin_settings() ) {
		wp_die( esc_html__( 'Only administrators can change privacy settings.', 'advanced-divi-forms' ), '', array( 'response' => 403 ) );
	}
	if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
		wp_die( esc_html__( 'Use a POST request to save privacy settings.', 'advanced-divi-forms' ), '', array( 'response' => 405 ) );
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The validated ID scopes the nonce below.
	$id = isset( $_POST['form_id'] ) && is_string( $_POST['form_id'] ) ? filter_var( wp_unslash( $_POST['form_id'] ), FILTER_VALIDATE_INT ) : 0;
	check_admin_referer( 'adf_privacy_review_' . $id );
	$form = $id > 0 ? get_post( $id ) : null;
	if ( ! $form || 'adf_form' !== $form->post_type || 'private' !== $form->post_status ) {
		wp_die( esc_html__( 'The form does not exist.', 'advanced-divi-forms' ), '', array( 'response' => 404 ) );
	}
	if ( ! isset( $_POST['manual_review'] ) || ! in_array( $_POST['manual_review'], array( '0', '1' ), true ) ) {
		wp_die( esc_html__( 'Choose how to handle privacy requests.', 'advanced-divi-forms' ), '', array( 'response' => 400 ) );
	}
	$value = '1' === $_POST['manual_review'] ? '1' : '0';
	update_post_meta( $id, '_adf_manual_privacy_review', $value );
	if ( get_post_meta( $id, '_adf_manual_privacy_review', true ) !== $value ) {
		wp_die( esc_html__( 'Could not save the privacy setting.', 'advanced-divi-forms' ), '', array( 'response' => 500 ) );
	}
	wp_safe_redirect( adf_forms_url( array( 'form_id' => $id ) ) . '#adf-review' );
	exit;
}

/**
 * Show the current mode even while the controls are collapsed.
 *
 * @param int $id Registered form ID.
 * @return void
 */
function adf_render_privacy_review( $id ) {
	if ( ! adf_can_manage_plugin_settings() ) {
		return;
	}
	$manual = '1' === get_post_meta( $id, '_adf_manual_privacy_review', true );
	$review = __( 'Manual review', 'advanced-divi-forms' );
	$match  = __( 'Exact email match', 'advanced-divi-forms' );
	?>
	<details id="adf-review">
		<summary><?php esc_html_e( 'Privacy requests for this form', 'advanced-divi-forms' ); ?>: <strong><?php echo esc_html( $manual ? $review : $match ); ?></strong></summary>
		<p id="adf-review-help"><?php esc_html_e( 'A matching email address does not prove who submitted the form. Manual review withholds all matching answers from WordPress privacy exports and erasures, including existing answers and Trash. Check identity separately. This does not affect Excel exports or automatic retention.', 'advanced-divi-forms' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="adf_set_privacy_review">
			<input type="hidden" name="form_id" value="<?php echo esc_attr( $id ); ?>">
			<?php wp_nonce_field( 'adf_privacy_review_' . $id ); ?>
			<label for="adf-review-mode"><?php esc_html_e( 'Processing mode', 'advanced-divi-forms' ); ?></label>
			<select id="adf-review-mode" name="manual_review" aria-describedby="adf-review-help">
				<option value="0" <?php selected( ! $manual ); ?>><?php echo esc_html( $match ); ?></option>
				<option value="1" <?php selected( $manual ); ?>><?php echo esc_html( $review ); ?></option>
			</select>
			<button type="submit" class="button"><?php esc_html_e( 'Save mode', 'advanced-divi-forms' ); ?></button>
		</form>
	</details>
	<?php
}

/**
 * Add the settings page beneath Forms.
 *
 * @return void
 */
function adf_register_privacy_menu() {
	add_submenu_page(
		'advanced-divi-forms',
		__( 'Privacy & Retention', 'advanced-divi-forms' ),
		__( 'Privacy & Retention', 'advanced-divi-forms' ),
		'manage_options',
		'adf-privacy',
		'adf_render_privacy_settings'
	);
}

/**
 * Persist an explicit retention decision, then return to the settings screen.
 *
 * @return void
 */
function adf_save_privacy_request() {
	if ( ! adf_can_manage_plugin_settings() ) {
		wp_die( esc_html__( 'You are not allowed to change retention settings.', 'advanced-divi-forms' ), '', array( 'response' => 403 ) );
	}
	if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'post' !== sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) {
		wp_die( esc_html__( 'Use a POST request to save privacy settings.', 'advanced-divi-forms' ), '', array( 'response' => 405 ) );
	}
	check_admin_referer( 'adf_save_privacy' );
	if ( ! empty( $_POST['adf_retention_enabled'] ) && ! isset( $_POST['adf_retention_days'] ) ) {
		wp_die( esc_html__( 'Enter a retention period before enabling deletion.', 'advanced-divi-forms' ), '', array( 'response' => 400 ) );
	}
	$days   = isset( $_POST['adf_retention_days'] ) && is_scalar( $_POST['adf_retention_days'] ) ? absint( $_POST['adf_retention_days'] ) : 0;
	$saved  = adf_save_retention_settings(
		array(
			'enabled' => ! empty( $_POST['adf_retention_enabled'] ),
			'days'    => $days,
		)
	);
	$status = is_wp_error( $saved ) ? 'invalid' : 'saved';
	wp_safe_redirect(
		add_query_arg(
			array(
				'page'        => 'adf-privacy',
				'adf_privacy' => $status,
			),
			admin_url( 'admin.php' )
		)
	);
	exit;
}

/**
 * Explain and control the opt-in deletion policy.
 *
 * @return void
 */
function adf_render_privacy_settings() {
	if ( ! adf_can_manage_plugin_settings() ) {
		wp_die( esc_html__( 'You are not allowed to access privacy settings.', 'advanced-divi-forms' ), '', array( 'response' => 403 ) );
	}
	$days     = adf_retention_days();
	$enabled  = adf_retention_enabled();
	$last_run = get_option( 'adf_retention_last_run' );
	$status   = isset( $_GET['adf_privacy'] ) && is_string( $_GET['adf_privacy'] ) ? sanitize_key( wp_unslash( $_GET['adf_privacy'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice after a nonce-protected redirect.
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Privacy & Retention', 'advanced-divi-forms' ); ?></h1>
		<?php if ( 'saved' === $status ) : ?>
			<div class="notice notice-success inline"><p><?php esc_html_e( 'Privacy settings saved.', 'advanced-divi-forms' ); ?></p></div>
		<?php elseif ( 'invalid' === $status ) : ?>
			<div class="notice notice-error inline"><p><?php esc_html_e( 'Choose a retention period between 1 and 3650 days, or switch automatic deletion off.', 'advanced-divi-forms' ); ?></p></div>
		<?php endif; ?>
		<p><?php esc_html_e( 'Stored answers are kept until someone deletes them. Automatic deletion is OFF by default and only runs for a period you configure here.', 'advanced-divi-forms' ); ?></p>
		<table class="widefat striped">
			<tbody>
				<tr><th scope="row"><?php esc_html_e( 'Automatic deletion', 'advanced-divi-forms' ); ?></th><td>
					<?php
					if ( $enabled ) {
						/* translators: %d: number of days after which stored answers are deleted. */
						echo esc_html( sprintf( __( 'Enabled after %d days', 'advanced-divi-forms' ), $days ) );
					} else {
						esc_html_e( 'Disabled — nothing is deleted automatically', 'advanced-divi-forms' );
					}
					?>
				</td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Last cleanup', 'advanced-divi-forms' ); ?></th><td>
					<?php
					if ( is_array( $last_run ) && ! empty( $last_run['time'] ) ) {
						/* translators: %1$s: date and time of the last cleanup, %2$d: number of deleted answers, %3$d: configured retention period in days. */
						echo esc_html( sprintf( __( '%1$s — %2$d submissions removed (configured period: %3$d days)', 'advanced-divi-forms' ), wp_date( 'Y-m-d H:i', (int) $last_run['time'] ), (int) ( $last_run['removed'] ?? 0 ), (int) ( $last_run['days'] ?? 0 ) ) );
					} else {
						esc_html_e( 'No cleanup has run yet.', 'advanced-divi-forms' );
					}
					?>
				</td></tr>
			</tbody>
		</table>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="adf-privacy-form">
			<input type="hidden" name="action" value="adf_save_privacy">
			<?php wp_nonce_field( 'adf_save_privacy' ); ?>
			<p><label><input type="checkbox" name="adf_retention_enabled" value="1" <?php checked( $enabled ); ?>> <?php esc_html_e( 'Permanently delete stored answers after the period below', 'advanced-divi-forms' ); ?></label></p>
			<p><label for="adf-retention-days"><?php esc_html_e( 'Retention period (days, 1–3650)', 'advanced-divi-forms' ); ?></label>
				<input type="number" id="adf-retention-days" name="adf_retention_days" min="1" max="3650" step="1" value="<?php echo esc_attr( $days ? $days : '' ); ?>"></p>
			<p class="description"><?php esc_html_e( 'This permanently deletes answers in Active and Trash once they are older than the period. It cannot be undone, forms and templates are never deleted, and up to 200 answers are removed per daily run. Only enable it where your privacy policy and consent cover it.', 'advanced-divi-forms' ); ?></p>
			<?php submit_button( __( 'Save privacy settings', 'advanced-divi-forms' ) ); ?>
		</form>
		<h2><?php esc_html_e( 'WordPress privacy tools', 'advanced-divi-forms' ); ?></h2>
		<p><?php esc_html_e( 'Use Tools → Export Personal Data or Tools → Erase Personal Data. An exact email match does not establish identity. For sensitive forms, open the submissions list and choose Privacy requests for this form → Manual review.', 'advanced-divi-forms' ); ?></p>
	</div>
	<?php
}
