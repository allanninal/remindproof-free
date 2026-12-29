/**
 * Remindproof's consent box on the block checkout (plan 3.3, spike S-2).
 * Plain script, no build step. Never pre-ticked; unticked again when the
 * words under it change; the form cannot be submitted unticked.
 */
( function () {
	var el = wp.element.createElement;
	var useEffect = wp.element.useEffect;
	var useState = wp.element.useState;
	var __ = wp.i18n.__;
	var CART = wc.wcBlocksData.CART_STORE_KEY;
	var VALIDATION = wc.wcBlocksData.VALIDATION_STORE_KEY;
	var KEY = 'remindproof-consent';

	function Consent( props ) {
		var set = props.checkoutExtensionData.setExtensionData;
		var ext = wp.data.useSelect( function ( select ) {
			var c = select( CART ).getCartData();
			return ( c && c.extensions && c.extensions.remindproof ) || {};
		}, [] );
		var has = !! ext.has_subscription;
		var state = useState( { checked: false, hash: '', changed: false } );
		var s = state[ 0 ], setS = state[ 1 ];

		// New words: untick, and say why, when the customer had ticked the old ones.
		useEffect( function () {
			if ( s.hash && ext.hash && s.hash !== ext.hash && s.checked ) {
				setS( { checked: false, hash: ext.hash, changed: true } );
			} else if ( s.hash !== ext.hash ) {
				setS( { checked: s.checked, hash: ext.hash, changed: s.changed } );
			}
		}, [ ext.hash ] );

		useEffect( function () {
			var v = wp.data.dispatch( VALIDATION );
			if ( has && ! s.checked ) {
				var e = {};
				e[ KEY ] = { message: __( 'Please tick the box to agree to the automatic renewal.', 'remindproof' ), hidden: false };
				v.setValidationErrors( e );
			} else {
				v.clearValidationError( KEY );
			}
			set( 'remindproof', 'consent', has && s.checked );
			set( 'remindproof', 'shown_hash', has ? ext.hash || '' : '' );
			return function () { v.clearValidationError( KEY ); };
		}, [ has, s.checked, ext.hash ] );

		if ( ! has ) {
			return null;
		}
		return el( 'div', { className: 'wc-block-components-checkbox remindproof-consent' },
			el( 'label', { htmlFor: 'remindproof-consent' },
				el( 'input', {
					type: 'checkbox',
					id: 'remindproof-consent',
					className: 'wc-block-components-checkbox__input',
					checked: s.checked,
					onChange: function ( e ) { setS( { checked: e.target.checked, hash: s.hash, changed: false } ); }
				} ),
				' ',
				el( 'span', { className: 'remindproof-disclosure', style: { whiteSpace: 'pre-line' } }, ext.text || '' )
			),
			s.changed ? el( 'p', { role: 'alert', className: 'remindproof-changed' }, __( 'The terms above changed. Please read them and tick the box again.', 'remindproof' ) ) : null,
			wc.blocksComponents && wc.blocksComponents.ValidationInputError ? el( wc.blocksComponents.ValidationInputError, { propertyName: KEY, elementId: 'remindproof-consent' } ) : null
		);
	}

	wc.blocksCheckout.registerCheckoutBlock( {
		metadata: { name: 'remindproof/consent', parent: [ 'woocommerce/checkout-fields-block' ], title: 'Remindproof consent', category: 'woocommerce', attributes: {} },
		component: Consent
	} );
} )();
