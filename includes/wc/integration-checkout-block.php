<?php
/**
 * Loads the consent block's script on the block checkout.
 *
 * @package Remindproof
 */

defined( 'ABSPATH' ) || exit;

use Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface;

final class Remindproof_Checkout_Block_Integration implements IntegrationInterface {

	public function get_name(): string {
		return 'remindproof';
	}

	public function initialize(): void {
		$file = REMINDPROOF_PATH . 'assets/js/checkout-block.js';
		wp_register_script(
			'remindproof-checkout-block',
			plugins_url( 'assets/js/checkout-block.js', REMINDPROOF_FILE ),
			array( 'wc-blocks-checkout', 'wc-blocks-data-store', 'wp-element', 'wp-data', 'wp-i18n' ),
			(string) filemtime( $file ),
			true
		);
		wp_set_script_translations( 'remindproof-checkout-block', 'remindproof', REMINDPROOF_PATH . 'languages' );
	}

	public function get_script_handles(): array {
		return array( 'remindproof-checkout-block' );
	}

	public function get_editor_script_handles(): array {
		return array();
	}

	public function get_script_data(): array {
		return array();
	}
}
