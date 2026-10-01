<?php
/**
 * Plugin Name: Direct Bank Transfer for EDD
 * Description: Adds a direct bank transfer payment method to Easy Digital Downloads with checkout instructions and gateway settings.
 * Version: 1.0.0
 * Author: Jose Mortellaro
 * Author URI: https://josemortellaro.com/
 * License: GPL-2.0+
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Requires at least: 5.0
 * Requires PHP: 7.4
 * Requires Plugins: easy-digital-downloads	
 * Tested up to: 6.9
 * Stable tag: 1.0.0
 * Tags: easy digital downloads, direct bank transfer, payment gateway
 * Requires: Easy Digital Downloads
 * Text Domain: direct-bank-transfer-for-edd
 * Domain Path: /languages/
 */

defined( 'ABSPATH' ) || exit;

/**
 * Bootstrap the gateway after EDD has loaded.
 *
 * @return void
 */
function dbtfe_bootstrap() {
	if ( ! function_exists( 'edd_get_payment_gateways' ) ) {
		return;
	}

	add_filter( 'edd_payment_gateways', 'dbtfe_register_gateway' );
	add_filter( 'edd_settings_sections_gateways', 'dbtfe_register_settings_section', 20, 1 );
	add_filter( 'edd_settings_gateways', 'dbtfe_register_settings', 20, 1 );
	add_filter( 'edd_is_gateway_setup_direct_bank_transfer', 'dbtfe_is_gateway_setup' );
	add_filter( 'edd_gateway_settings_url_direct_bank_transfer', 'dbtfe_get_settings_url' );
	add_filter( 'edd_enabled_payment_gateways_before_sort', 'dbtfe_maybe_limit_gateway_by_download', 20, 1 );

	add_action( 'edd_direct_bank_transfer_cc_form', 'dbtfe_render_checkout_details' );
	add_action( 'edd_gateway_direct_bank_transfer', 'dbtfe_process_payment' );
	add_action( 'edd_meta_box_settings_fields', 'dbtfe_render_download_setting', 40, 2 );
	add_action( 'edd_save_download', 'dbtfe_save_download_setting', 20, 2 );

	add_filter( 'edd_payment_confirm_direct_bank_transfer', 'dbtfe_render_confirmation_page' );
}
add_action( 'plugins_loaded', 'dbtfe_bootstrap', 20 );

/**
 * Register the payment gateway.
 *
 * @param array $gateways Registered gateways.
 * @return array
 */
function dbtfe_register_gateway( $gateways ) {
	$gateways['direct_bank_transfer'] = array(
		'admin_label'    => __( 'Direct Bank Transfer', 'direct-bank-transfer-for-edd' ),
		'checkout_label' => __( 'Direct Bank Transfer', 'direct-bank-transfer-for-edd' ),
	);

	return $gateways;
}

/**
 * Register the gateway settings section.
 *
 * @param array $sections Gateway settings sections.
 * @return array
 */
function dbtfe_register_settings_section( $sections ) {
	$sections['direct_bank_transfer'] = __( 'Direct Bank Transfer', 'direct-bank-transfer-for-edd' );

	return $sections;
}

/**
 * Register the gateway settings.
 *
 * @param array $settings Gateway settings.
 * @return array
 */
function dbtfe_register_settings( $settings ) {
	$settings['direct_bank_transfer'] = array(
		'dbtfe_section_header'         => array(
			'id'   => 'dbtfe_section_header',
			'name' => '<h3>' . esc_html__( 'Direct Bank Transfer', 'direct-bank-transfer-for-edd' ) . '</h3>',
			'desc' => '',
			'type' => 'header',
		),
		'dbtfe_enable_per_download'    => array(
			'id'    => 'dbtfe_enable_per_download',
			'name'  => __( 'Availability by Download', 'direct-bank-transfer-for-edd' ),
			'check' => __( 'Show Direct Bank Transfer only when enabled in the individual download', 'direct-bank-transfer-for-edd' ),
			'desc'  => __( 'If disabled, Direct Bank Transfer is available for all eligible downloads whenever the gateway is active.', 'direct-bank-transfer-for-edd' ),
			'type'  => 'checkbox_toggle',
		),
		'dbtfe_cart_match_mode'        => array(
			'id'      => 'dbtfe_cart_match_mode',
			'name'    => __( 'Cart Matching Rule', 'direct-bank-transfer-for-edd' ),
			'desc'    => __( 'When availability by download is enabled, choose whether Direct Bank Transfer should appear only if all downloads in the cart allow it or already if at least one download allows it.', 'direct-bank-transfer-for-edd' ),
			'type'    => 'select',
			'std'     => 'all',
			'options' => array(
				'all' => __( 'Show only when all downloads in the cart enable bank transfer', 'direct-bank-transfer-for-edd' ),
				'any' => __( 'Show when at least one download in the cart enables bank transfer', 'direct-bank-transfer-for-edd' ),
			),
		),
		'dbtfe_checkout_title'         => array(
			'id'   => 'dbtfe_checkout_title',
			'name' => __( 'Checkout Title', 'direct-bank-transfer-for-edd' ),
			'desc' => __( 'This title is shown when the customer selects Direct Bank Transfer during checkout.', 'direct-bank-transfer-for-edd' ),
			'type' => 'text',
			'std'  => __( 'Pay by direct bank transfer', 'direct-bank-transfer-for-edd' ),
		),
		'dbtfe_checkout_instructions'  => array(
			'id'   => 'dbtfe_checkout_instructions',
			'name' => __( 'Checkout Instructions', 'direct-bank-transfer-for-edd' ),
			'desc' => __( 'Explain how the customer should complete the transfer. This is shown on checkout and on the confirmation page.', 'direct-bank-transfer-for-edd' ),
			'type' => 'textarea',
			'std'  => __( 'Please transfer the order total to the bank account below. Your order will be processed after the payment has been received.', 'direct-bank-transfer-for-edd' ),
		),
		'dbtfe_bank_details'           => array(
			'id'          => 'dbtfe_bank_details',
			'name'        => __( 'Bank Details', 'direct-bank-transfer-for-edd' ),
			'desc'        => __( 'These bank details are shown to the customer during checkout and again on the confirmation page. Use one line per detail.', 'direct-bank-transfer-for-edd' ),
			'type'        => 'textarea',
			'placeholder' => "Bank: Example Bank\nAccount Name: Your Company\nIBAN: XX00 0000 0000 0000 0000 0000\nBIC/SWIFT: ABCDXX00",
		),
		'dbtfe_confirmation_message'   => array(
			'id'   => 'dbtfe_confirmation_message',
			'name' => __( 'Confirmation Message', 'direct-bank-transfer-for-edd' ),
			'desc' => __( 'Shown after checkout once the pending order has been created.', 'direct-bank-transfer-for-edd' ),
			'type' => 'textarea',
			'std'  => __( 'Your order has been received and is currently on hold until the bank transfer arrives.', 'direct-bank-transfer-for-edd' ),
		),
	);

	return $settings;
}

/**
 * Determine if the gateway is configured.
 *
 * @param bool $is_setup Current setup status.
 * @return bool
 */
function dbtfe_is_gateway_setup( $is_setup = false ) {
	return '' !== trim( dbtfe_get_bank_details() );
}

/**
 * Return the EDD settings URL for this gateway.
 *
 * @param string $url Current settings URL.
 * @return string
 */
function dbtfe_get_settings_url( $url = '' ) {
	return edd_get_admin_url(
		array(
			'page'    => 'edd-settings',
			'tab'     => 'gateways',
			'section' => 'direct_bank_transfer',
		)
	);
}

/**
 * Render the bank details in checkout when the gateway is selected.
 *
 * @return void
 */
function dbtfe_render_checkout_details() {
	echo wp_kses_post( dbtfe_get_gateway_notice_markup() );
}

/**
 * Limit gateway availability based on per-download settings.
 *
 * @param array $gateways Enabled gateways.
 * @return array
 */
function dbtfe_maybe_limit_gateway_by_download( $gateways ) {
	if ( is_admin() || ! isset( $gateways['direct_bank_transfer'] ) ) {
		return $gateways;
	}

	if ( ! dbtfe_is_per_download_mode_enabled() ) {
		return $gateways;
	}

	if ( ! dbtfe_cart_allows_gateway() ) {
		unset( $gateways['direct_bank_transfer'] );
	}

	return $gateways;
}

/**
 * Process the checkout for the bank transfer gateway.
 *
 * @param array $purchase_data Purchase data.
 * @return void
 */
function dbtfe_process_payment( $purchase_data ) {
	if ( ! wp_verify_nonce( $purchase_data['gateway_nonce'], 'edd-gateway' ) ) {
		wp_die( esc_html__( 'Nonce verification has failed.', 'direct-bank-transfer-for-edd' ), esc_html__( 'Error', 'direct-bank-transfer-for-edd' ), array( 'response' => 403 ) );
	}

	if ( ! dbtfe_cart_allows_gateway() ) {
		edd_set_error( 'dbtfe_gateway_not_available', __( 'Direct Bank Transfer is not available for the selected download(s).', 'direct-bank-transfer-for-edd' ) );
		edd_send_back_to_checkout( '?payment-mode=direct_bank_transfer' );
		return;
	}

	$snapshot = dbtfe_get_gateway_display_data();

	if ( '' === trim( $snapshot['bank_details'] ) ) {
		edd_set_error( 'dbtfe_missing_bank_details', __( 'Direct Bank Transfer is not configured yet. Please choose another payment method or contact us.', 'direct-bank-transfer-for-edd' ) );
		edd_send_back_to_checkout( '?payment-mode=direct_bank_transfer' );
		return;
	}

	$payment_data = array(
		'price'        => $purchase_data['price'],
		'user_email'   => $purchase_data['user_email'],
		'purchase_key' => $purchase_data['purchase_key'],
		'downloads'    => $purchase_data['downloads'],
		'user_info'    => $purchase_data['user_info'],
		'cart_details' => $purchase_data['cart_details'],
		'gateway'      => 'direct_bank_transfer',
		'status'       => 'pending',
	);

	$order_id = edd_build_order( $payment_data );

	if ( ! $order_id ) {
		edd_record_gateway_error(
			__( 'Direct Bank Transfer Error', 'direct-bank-transfer-for-edd' ),
			sprintf(
				/* translators: %s: order payload */
				__( 'Order creation failed while processing a direct bank transfer order. Payment data: %s', 'direct-bank-transfer-for-edd' ),
				wp_json_encode( $payment_data )
			),
			$order_id
		);

		edd_send_back_to_checkout( '?payment-mode=direct_bank_transfer' );
		return;
	}

	edd_update_order_meta( $order_id, '_dbtfe_details_snapshot', $snapshot );

	$note  = __( 'Awaiting payment by direct bank transfer.', 'direct-bank-transfer-for-edd' );
	$note .= "\n\n" . __( 'Instructions shown to the customer:', 'direct-bank-transfer-for-edd' );
	$note .= "\n" . $snapshot['instructions'];
	$note .= "\n\n" . __( 'Bank details shown to the customer:', 'direct-bank-transfer-for-edd' );
	$note .= "\n" . $snapshot['bank_details'];

	edd_insert_payment_note( $order_id, $note );

	edd_empty_cart();
	edd_send_to_success_page(
		'?payment-confirmation=direct_bank_transfer&payment-id=' . rawurlencode( (string) $order_id )
	);
}

/**
 * Prepend the bank transfer instructions on the confirmation page.
 *
 * @param string $content Existing page content.
 * @return string
 */
function dbtfe_render_confirmation_page( $content ) {
	$order_id = filter_input( INPUT_GET, 'payment-id', FILTER_SANITIZE_NUMBER_INT );
	$order_id = $order_id ? absint( $order_id ) : 0;

	if ( empty( $order_id ) ) {
		return $content;
	}

	$order = edd_get_order( $order_id );
	if ( ! $order || 'direct_bank_transfer' !== $order->gateway ) {
		return $content;
	}

	return dbtfe_get_gateway_notice_markup( $order_id, true ) . $content;
}

/**
 * Build the gateway notice HTML.
 *
 * @param int  $order_id            Order ID.
 * @param bool $include_status_copy Whether to include the confirmation message.
 * @return string
 */
function dbtfe_get_gateway_notice_markup( $order_id = 0, $include_status_copy = false ) {
	$data = dbtfe_get_gateway_display_data( $order_id );

	if ( '' === trim( $data['bank_details'] ) ) {
		return '';
	}

	ob_start();
	?>
	<fieldset id="dbtfe-bank-transfer-details" class="edd-do-validate">
		<legend><?php echo esc_html( $data['title'] ); ?></legend>

		<div class="edd-alert edd-alert-info">
			<?php if ( $include_status_copy && '' !== trim( $data['confirmation_message'] ) ) : ?>
				<p><strong><?php echo esc_html( $data['confirmation_message'] ); ?></strong></p>
			<?php endif; ?>

			<?php if ( '' !== trim( $data['instructions'] ) ) : ?>
				<?php echo wp_kses_post( $data['instructions'] ); ?>
			<?php endif; ?>

			<p><strong><?php esc_html_e( 'Bank details', 'direct-bank-transfer-for-edd' ); ?></strong></p>
			<p><?php echo wp_kses_post( nl2br( $data['bank_details'] ) ); ?></p>
		</div>
	</fieldset>
	<?php

	return ob_get_clean();
}

/**
 * Get the configured bank details.
 *
 * @return string
 */
function dbtfe_get_bank_details() {
	return (string) edd_get_option( 'dbtfe_bank_details', '' );
}

/**
 * Determine if per-download mode is enabled.
 *
 * @return bool
 */
function dbtfe_is_per_download_mode_enabled() {
	return (bool) edd_get_option( 'dbtfe_enable_per_download', false );
}

/**
 * Get the cart matching mode for per-download availability.
 *
 * @return string
 */
function dbtfe_get_cart_match_mode() {
	$mode = (string) edd_get_option( 'dbtfe_cart_match_mode', 'all' );

	return in_array( $mode, array( 'all', 'any' ), true ) ? $mode : 'all';
}

/**
 * Render the per-download checkbox in the EDD download editor.
 *
 * @param int          $post_id  Download ID.
 * @param EDD_Download $download Download object.
 * @return void
 */
function dbtfe_render_download_setting( $post_id, $download = null ) {
	if ( ! current_user_can( 'edit_product', $post_id ) ) {
		return;
	}

	$enabled                   = dbtfe_is_gateway_enabled_for_download( $post_id );
	$per_download_mode_enabled = dbtfe_is_per_download_mode_enabled();
	$cart_match_mode           = dbtfe_get_cart_match_mode();
	?>
	<div class="edd-form-group edd-toggle">
		<div class="edd-form-group__control">
			<label for="dbtfe_enable_for_download">
				<input
					type="checkbox"
					name="dbtfe_enable_for_download"
					id="dbtfe_enable_for_download"
					value="1"
					<?php checked( $enabled ); ?>
				/>
				<?php esc_html_e( 'Enable Direct Bank Transfer for this download', 'direct-bank-transfer-for-edd' ); ?>
			</label>
		</div>
		<p class="description edd-form-group__help">
			<?php if ( 'any' === $cart_match_mode ) : ?>
				<?php esc_html_e( 'When enabled, this download can make Direct Bank Transfer available in the cart even if only one product in the cart has this option enabled.', 'direct-bank-transfer-for-edd' ); ?>
			<?php else : ?>
				<?php esc_html_e( 'When enabled, this download can be purchased with Direct Bank Transfer. If the cart contains multiple downloads, all of them must enable this option.', 'direct-bank-transfer-for-edd' ); ?>
			<?php endif; ?>
			<?php if ( ! $per_download_mode_enabled ) : ?>
				<br />
				<?php esc_html_e( 'At the moment this setting is not used because the global "Availability by Download" option is disabled.', 'direct-bank-transfer-for-edd' ); ?>
			<?php endif; ?>
		</p>
	</div>
	<?php
}

/**
 * Save the per-download checkbox state.
 *
 * @param int     $post_id Download ID.
 * @param WP_Post $post    Post object.
 * @return void
 */
function dbtfe_save_download_setting( $post_id, $post ) {
	if ( ! current_user_can( 'edit_product', $post_id ) || 'download' !== $post->post_type ) {
		return;
	}

	if (
		! isset( $_POST['edd_download_meta_box_nonce'] ) ||
		! wp_verify_nonce(
			sanitize_text_field( wp_unslash( $_POST['edd_download_meta_box_nonce'] ) ),
			'edd_metabox_download_details'
		)
	) {
		return;
	}

	if ( isset( $_POST['dbtfe_enable_for_download'] ) ) {
		update_post_meta( $post_id, '_dbtfe_enable_for_download', 1 );
	} else {
		delete_post_meta( $post_id, '_dbtfe_enable_for_download' );
	}
}

/**
 * Determine whether the gateway is enabled for a download.
 *
 * @param int $download_id Download ID.
 * @return bool
 */
function dbtfe_is_gateway_enabled_for_download( $download_id ) {
	return (bool) get_post_meta( $download_id, '_dbtfe_enable_for_download', true );
}

/**
 * Determine whether the current cart can use the gateway.
 *
 * @return bool
 */
function dbtfe_cart_allows_gateway() {
	if ( ! dbtfe_is_per_download_mode_enabled() ) {
		return true;
	}

	$cart_contents = function_exists( 'edd_get_cart_contents' ) ? edd_get_cart_contents() : array();
	$cart_match_mode = dbtfe_get_cart_match_mode();

	if ( empty( $cart_contents ) ) {
		return false;
	}

	$has_enabled_download = false;

	foreach ( $cart_contents as $item ) {
		$is_enabled_for_download = ! empty( $item['id'] ) && dbtfe_is_gateway_enabled_for_download( absint( $item['id'] ) );

		if ( 'any' === $cart_match_mode && $is_enabled_for_download ) {
			return true;
		}

		if ( 'all' === $cart_match_mode && ! $is_enabled_for_download ) {
			return false;
		}

		$has_enabled_download = $has_enabled_download || $is_enabled_for_download;
	}

	return 'all' === $cart_match_mode ? true : $has_enabled_download;
}

/**
 * Get the display copy for checkout/confirmation.
 *
 * @param int $order_id Optional order ID to load a snapshot from.
 * @return array
 */
function dbtfe_get_gateway_display_data( $order_id = 0 ) {
	$data = array(
		'title'                => (string) edd_get_option( 'dbtfe_checkout_title', __( 'Pay by direct bank transfer', 'direct-bank-transfer-for-edd' ) ),
		'instructions'         => (string) edd_get_option( 'dbtfe_checkout_instructions', __( 'Please transfer the order total to the bank account below. Your order will be processed after the payment has been received.', 'direct-bank-transfer-for-edd' ) ),
		'bank_details'         => dbtfe_get_bank_details(),
		'confirmation_message' => (string) edd_get_option( 'dbtfe_confirmation_message', __( 'Your order has been received and is currently on hold until the bank transfer arrives.', 'direct-bank-transfer-for-edd' ) ),
	);

	if ( ! empty( $order_id ) ) {
		$snapshot = edd_get_order_meta( $order_id, '_dbtfe_details_snapshot', true );
		if ( is_array( $snapshot ) ) {
			$data = wp_parse_args( $snapshot, $data );
		}
	}

	return $data;
}
