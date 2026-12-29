<?php
/**
 * Consent on the block checkout (plan 3.3, spike S-2): a custom inner block,
 * remindproof/consent, fed through Store API extension data.
 *
 * - The Additional Checkout Fields API was rejected: its label is fixed when it
 *   is registered, so it cannot state the cart's price, period and trial (S-2).
 * - The block is put before the Place order button at render time
 *   (render_block_data), so no one has to edit the checkout page.
 * - The browser will not submit the form unticked. The server decides the rest:
 *   a tick against words that have since changed is always refused; no tick at
 *   all (an express wallet, a bare Store API call) places the order and records
 *   consent as missing, unless the store requires consent on every order. That
 *   default is the owner's decision for wallet taps (plan 8.3 item 6), which the
 *   server cannot tell apart from other requests that skipped the box.
 * - Never trusts words sent by the browser: the record keeps the server's own text.
 *
 * @package Remindproof
 */

defined( 'ABSPATH' ) || exit;

use Automattic\WooCommerce\StoreApi\Exceptions\RouteException;
use Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema;
use Automattic\WooCommerce\StoreApi\Schemas\V1\CheckoutSchema;

final class Remindproof_Checkout_Block {

	public const BLOCK = 'remindproof/consent';

	public static function boot(): void {
		add_action( 'woocommerce_init', array( self::class, 'register' ) );
		add_action( 'woocommerce_blocks_checkout_block_registration', array( self::class, 'integration' ) );
		add_filter( 'render_block_data', array( self::class, 'inject' ) );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( self::class, 'capture' ), 10, 2 );
	}

	public static function register(): void {
		if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
			return;
		}
		woocommerce_store_api_register_endpoint_data(
			array(
				'endpoint'        => CartSchema::IDENTIFIER,
				'namespace'       => 'remindproof',
				'data_callback'   => static function (): array {
					$has = Remindproof_Disclosure::cart_has_subscription();
					$d   = $has ? Remindproof_Disclosure::current() : array(
						'text' => '',
						'hash' => '',
					);
					return array(
						'has_subscription' => $has,
						'text'             => $d['text'],
						'hash'             => $d['hash'],
					);
				},
				'schema_callback' => static fn(): array => array(
					'has_subscription' => array(
						'type'     => 'boolean',
						'readonly' => true,
					),
					'text'             => array(
						'type'     => 'string',
						'readonly' => true,
					),
					'hash'             => array(
						'type'     => 'string',
						'readonly' => true,
					),
				),
				'schema_type'     => ARRAY_A,
			)
		);
		woocommerce_store_api_register_endpoint_data(
			array(
				'endpoint'        => CheckoutSchema::IDENTIFIER,
				'namespace'       => 'remindproof',
				'schema_callback' => static fn(): array => array(
					'consent'    => array( 'type' => array( 'boolean', 'null' ) ),
					'shown_hash' => array( 'type' => array( 'string', 'null' ) ),
				),
				'schema_type'     => ARRAY_A,
			)
		);
		register_block_type(
			self::BLOCK,
			array( 'render_callback' => static fn(): string => '<div data-block-name="' . esc_attr( self::BLOCK ) . '" class="wp-block-remindproof-consent"></div>' )
		);
	}

	/** @param object $registry WooCommerce's IntegrationRegistry. */
	public static function integration( $registry ): void {
		require_once REMINDPROOF_PATH . 'includes/wc/integration-checkout-block.php';
		$registry->register( new Remindproof_Checkout_Block_Integration() );
	}

	/** Puts the block before the Place order button, in the saved page's place, without editing the page. */
	public static function inject( array $block ): array {
		if ( 'woocommerce/checkout-fields-block' !== ( $block['blockName'] ?? '' ) || empty( $block['innerBlocks'] ) ) {
			return $block;
		}
		foreach ( $block['innerBlocks'] as $inner ) {
			if ( self::BLOCK === ( $inner['blockName'] ?? '' ) ) {
				return $block; // Already placed by the merchant.
			}
		}
		$ours    = array(
			'blockName'    => self::BLOCK,
			'attrs'        => array(),
			'innerBlocks'  => array(),
			'innerHTML'    => '',
			'innerContent' => array(),
		);
		$blocks  = array();
		$content = array();
		$i       = 0;
		foreach ( $block['innerContent'] as $piece ) {
			if ( null !== $piece ) {
				$content[] = $piece;
				continue;
			}
			$inner = $block['innerBlocks'][ $i++ ] ?? null;
			if ( null === $inner ) {
				continue;
			}
			if ( 'woocommerce/checkout-actions-block' === ( $inner['blockName'] ?? '' ) ) {
				$blocks[]  = $ours;
				$content[] = null;
			}
			$blocks[]  = $inner;
			$content[] = null;
		}
		$block['innerBlocks']  = $blocks;
		$block['innerContent'] = $content;

		return $block;
	}

	/**
	 * @param WC_Order        $order
	 * @param WP_REST_Request $request
	 * @throws RouteException When a tick is for other words, or the store requires consent and there is none.
	 */
	public static function capture( $order, $request ): void {
		if ( ! Remindproof_Disclosure::cart_has_subscription() ) {
			return;
		}
		$ext     = (array) ( $request['extensions']['remindproof'] ?? array() );
		$ticked  = true === ( $ext['consent'] ?? null );
		$current = Remindproof_Disclosure::current();

		if ( $ticked && ! hash_equals( $current['hash'], (string) ( $ext['shown_hash'] ?? '' ) ) ) {
			throw new RouteException( 'remindproof_consent_changed', esc_html__( 'The subscription terms have changed. Please read them again and tick the box.', 'remindproof' ), 409 );
		}
		if ( ! $ticked && ! empty( Remindproof_Settings::get()['require_consent'] ) ) {
			throw new RouteException( 'remindproof_consent_required', esc_html__( 'Please tick the box to agree to the automatic renewal.', 'remindproof' ), 400 );
		}

		$order->update_meta_data(
			Remindproof_Checkout_Classic::META,
			array(
				'status'       => $ticked ? 'given' : 'missing',
				'channel'      => 'block',
				'at'           => gmdate( 'Y-m-d H:i:s' ),
				'text'         => $current['text'],
				'text_version' => $current['version'],
				'text_hash'    => $current['hash'],
				'ip'           => Remindproof_Consent_Record::ip_for_storage( WC_Geolocation::get_ip_address(), Remindproof_Settings::ip_mode_for( $order->get_billing_country() ) ),
				'user_agent'   => substr( wc_get_user_agent(), 0, 255 ),
			)
		);
	}
}
