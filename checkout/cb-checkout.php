<?php
/**
 v1
 * Cute Baby Shop — simplified classic checkout + branded checkout UI.
 *
 * Keeps the checkout to name, delivery town and phone while preserving the
 * billing country internally for WooCommerce tax/shipping compatibility.
 *
 * The presentation layer (CSS + phone dialog) is injected only on the classic
 * checkout page at /new-checkout/. Gateway and server validation are unchanged;
 * no-JS visitors simply get the native checkout form.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * True only for the exact /new-checkout/ URL (query strings ignored).
 *
 * Comparing the request path instead of is_page() keeps every hook below
 * scoped to this single URL and automatically excludes checkout endpoints
 * such as /new-checkout/order-pay/ and /new-checkout/order-received/.
 *
 * @return bool
 */
if ( ! function_exists( 'cb_is_new_checkout_page' ) ) {
    function cb_is_new_checkout_page() {
        if ( ! function_exists( 'home_url' ) || ! function_exists( 'wp_parse_url' ) || ! function_exists( 'untrailingslashit' ) ) {
            return false;
        }

        $target  = wp_parse_url( home_url( '/new-checkout/' ), PHP_URL_PATH );
        $request = isset( $_SERVER['REQUEST_URI'] )
            ? wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH )
            : '';

        if ( empty( $target ) || empty( $request ) ) {
            return false;
        }

        if ( untrailingslashit( $request ) !== untrailingslashit( $target ) ) {
            return false;
        }

        // Exclude checkout endpoints even with plain permalinks (?order-received=…).
        if ( function_exists( 'is_order_received_page' ) && is_order_received_page() ) {
            return false;
        }

        if ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-pay' ) ) {
            return false;
        }

        return true;
    }
}

/* -------------------------------------------------------------------------
 * 1. Simplify the checkout fields
 * ---------------------------------------------------------------------- */
add_filter( 'woocommerce_checkout_fields', function ( $fields ) {
    if ( ! cb_is_new_checkout_page() ) {
        return $fields;
    }

    $keep = array(
        'billing_first_name',
        'billing_last_name',
        'billing_city',
        'billing_address_1',
        'billing_phone',
        'billing_country',
    );

    foreach ( array_keys( $fields['billing'] ) as $key ) {
        if ( ! in_array( $key, $keep, true ) ) {
            unset( $fields['billing'][ $key ] );
        }
    }

    $fields['billing']['billing_first_name']['priority'] = 10;
    $fields['billing']['billing_last_name']['priority']  = 20;

    $fields['billing']['billing_city']['label']       = 'Delivery town';
    $fields['billing']['billing_city']['placeholder'] = 'Town for delivery';
    $fields['billing']['billing_city']['required']    = true;
    $fields['billing']['billing_city']['priority']    = 30;

    $fields['billing']['billing_address_1'] = array(
        'type'        => 'text',
        'label'       => 'Building / street / estate / upcountry town',
        'placeholder' => 'e.g. Kimathi Street, Eagle House 2nd Flr / Kilimani Wood Ave',
        'required'    => true,
        'class'       => array( 'form-row-wide' ),
        'priority'    => 35,
    );

    $fields['billing']['billing_phone']['label']       = 'M-Pesa phone number';
    $fields['billing']['billing_phone']['placeholder'] = 'M-Pesa phone number';
    $fields['billing']['billing_phone']['required']    = true;
    $fields['billing']['billing_phone']['priority']    = 40;

    // Keep the store country in the order data without adding another customer field.
    $fields['billing']['billing_country']['type']     = 'hidden';
    $fields['billing']['billing_country']['required'] = false;
    $fields['billing']['billing_country']['default']  = 'KE';
    $fields['billing']['billing_country']['priority'] = 50;

    $fields['shipping'] = array();
    unset( $fields['order']['order_comments'] );

    return $fields;
}, 20 );

add_filter( 'woocommerce_checkout_get_value', function ( $value, $input ) {
    if ( ! cb_is_new_checkout_page() ) {
        return $value;
    }

    if ( 'billing_country' === $input && empty( $value ) ) {
        return 'KE';
    }

    return $value;
}, 10, 2 );

add_filter( 'woocommerce_cart_needs_shipping_address', function ( $needs_shipping_address ) {
    return cb_is_new_checkout_page() ? false : $needs_shipping_address;
} );
add_filter( 'woocommerce_enable_order_notes_field', function ( $enabled ) {
    return cb_is_new_checkout_page() ? false : $enabled;
} );
add_filter( 'woocommerce_ship_to_different_address_checked', function ( $checked ) {
    return cb_is_new_checkout_page() ? false : $checked;
} );

add_action( 'wp_head', function () {
    if ( cb_is_new_checkout_page() ) {
        echo '<style id="cb-simplified-checkout">#billing_country_field{display:none!important}</style>';
    }
} );

/* -------------------------------------------------------------------------
 * 2. Delivery or shop pickup selection
 * ---------------------------------------------------------------------- */

/**
 * Delivery / pickup options and their fees (in KES).
 *
 * @return array
 */
if ( ! function_exists( 'cb_delivery_options' ) ) {
    function cb_delivery_options() {
        return array(
            'cbd_free'      => array(
                'id'        => 'shipping_method_0_cbd',
                'title'     => 'Nairobi CBD Same-Day',
                'detail'    => 'Free delivery for orders before 12pm',
                'fee'       => 0,
                'fee_label' => 'Free',
            ),
            'nairobi_rider' => array(
                'id'        => 'shipping_method_0_rider',
                'title'     => 'Nairobi Estates Rider',
                'detail'    => 'Same-day doorstep delivery (Westlands, Kilimani, South B/C, Kasarani) · Pay on Delivery eligible',
                'fee'       => 250,
                'fee_label' => 'KSH 250.00',
            ),
            'agro_pickup'   => array(
                'id'        => 'shipping_method_0_agro',
                'title'     => 'Pickup: Town (Agro House)',
                'detail'    => 'Moi Avenue, Agro House, 3rd Floor Room 9 · Ready in 2 hrs',
                'fee'       => 0,
                'fee_label' => 'Free',
            ),
            'rongai_pickup' => array(
                'id'        => 'shipping_method_0_rongai',
                'title'     => 'Pickup: Ongata Rongai Shop',
                'detail'    => 'Next to Equity Bank · Mon–Sat 8am–8:30pm, Sun 9am–7pm',
                'fee'       => 0,
                'fee_label' => 'Free',
            ),
            'upcountry'     => array(
                'id'        => 'shipping_method_0_upcountry',
                'title'     => 'Upcountry Courier (G4S / Wells Fargo)',
                'detail'    => '1–2 business days across Kenya (Mombasa, Kisumu, Nakuru, Eldoret)',
                'fee'       => 450,
                'fee_label' => 'KSH 450.00',
            ),
        );
    }
}

/**
 * Default selected delivery option.
 *
 * @return string
 */
if ( ! function_exists( 'cb_default_delivery_method' ) ) {
    function cb_default_delivery_method() {
        return 'nairobi_rider';
    }
}

/**
 * Render the "2. Delivery or Shop Pickup" section inside the checkout's
 * right-hand details column (the native shipping area).
 */
if ( ! function_exists( 'cb_render_delivery_section' ) ) {
    function cb_render_delivery_section() {
        if ( ! cb_is_new_checkout_page() ) {
            return;
        }

        $options = cb_delivery_options();
        $default = cb_default_delivery_method();
        ?>
        <div class="woocommerce-shipping-fields">
            <h3>2. Delivery or Shop Pickup</h3>

            <ul id="shipping_method" class="woocommerce-shipping-methods">
                <?php foreach ( $options as $key => $option ) : ?>
                    <li>
                        <input type="radio" name="cb_delivery_method" id="<?php echo esc_attr( $option['id'] ); ?>" value="<?php echo esc_attr( $key ); ?>" class="shipping_method" <?php checked( $key, $default ); ?>>
                        <label for="<?php echo esc_attr( $option['id'] ); ?>">
                            <span><?php echo esc_html( $option['title'] ); ?></span>
                            <span class="cb-delivery-option__detail"><?php echo esc_html( $option['detail'] ); ?></span>
                        </label>
                        <span class="cb-delivery-option__fee"><?php echo esc_html( $option['fee_label'] ); ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>

            <div class="cb-delivery-location-slot"></div>
        </div>
        <?php
    }
}

add_action( 'woocommerce_checkout_shipping', 'cb_render_delivery_section', 10 );

// The native shipping form is replaced by the section above on this page.
add_action( 'template_redirect', function () {
    if ( cb_is_new_checkout_page() ) {
        remove_action( 'woocommerce_checkout_shipping', 'woocommerce_checkout_shipping', 10 );
    }
} );

/**
 * True while WooCommerce is calculating checkout totals — either on the
 * checkout page itself or during the wc-ajax update_order_review request.
 *
 * @return bool
 */
if ( ! function_exists( 'cb_is_checkout_calc' ) ) {
    function cb_is_checkout_calc() {
        if ( function_exists( 'is_checkout' ) && is_checkout()
            && ! ( function_exists( 'is_order_received_page' ) && is_order_received_page() )
            && ! ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-pay' ) ) ) {
            return true;
        }

        if ( isset( $_GET['wc-ajax'] ) ) {
            $wc_ajax = sanitize_text_field( wp_unslash( $_GET['wc-ajax'] ) );
            return in_array( $wc_ajax, array( 'update_order_review', 'checkout' ), true );
        }

        return false;
    }
}

/**
 * Read the chosen delivery method from the current request.
 *
 * During update_order_review the checkout fields arrive as a serialized
 * `post_data` string, while the final place-order POST carries the field
 * directly. No session fallback: the UI resets to the checked default on
 * reload, so a stale session value could charge a fee the customer cannot see.
 *
 * @return string
 */
if ( ! function_exists( 'cb_get_posted_delivery_method' ) ) {
    function cb_get_posted_delivery_method() {
        if ( isset( $_POST['cb_delivery_method'] ) ) {
            return sanitize_text_field( wp_unslash( $_POST['cb_delivery_method'] ) );
        }

        if ( isset( $_POST['post_data'] ) && is_string( $_POST['post_data'] ) ) {
            $data = array();
            parse_str( wp_unslash( $_POST['post_data'] ), $data );
            if ( isset( $data['cb_delivery_method'] ) ) {
                return sanitize_text_field( $data['cb_delivery_method'] );
            }
        }

        return '';
    }
}

/**
 * Charge the delivery fee for the selected option.
 */
add_action( 'woocommerce_cart_calculate_fees', function ( $cart ) {
    if ( is_admin() && ! wp_doing_ajax() ) {
        return;
    }

    if ( ! cb_is_checkout_calc() ) {
        return;
    }

    $method  = cb_get_posted_delivery_method();
    $options = cb_delivery_options();

    // Match the radio that renders as checked when nothing was submitted yet.
    if ( '' === $method ) {
        $method = cb_default_delivery_method();
    }

    if ( isset( $options[ $method ] ) && $options[ $method ]['fee'] > 0 ) {
        $cart->add_fee( $options[ $method ]['title'], (float) $options[ $method ]['fee'], false );
    }
}, 20 );

/**
 * Validate the choice on the enhanced (JS) checkout only, so no-JS visitors
 * still fall back to the native form.
 */
add_action( 'woocommerce_checkout_process', function () {
    if ( ! cb_is_checkout_calc() ) {
        return;
    }

    if ( isset( $_POST['cb_checkout_enhanced'] ) && empty( $_POST['cb_delivery_method'] ) ) {
        wc_add_notice( 'Please select a delivery or shop pickup option.', 'error' );
    }
} );

/**
 * Store the selected option on the order.
 */
add_action( 'woocommerce_checkout_update_order_meta', function ( $order_id ) {
    if ( empty( $_POST['cb_delivery_method'] ) ) {
        return;
    }

    $method  = sanitize_text_field( wp_unslash( $_POST['cb_delivery_method'] ) );
    $options = cb_delivery_options();

    if ( isset( $options[ $method ] ) ) {
        update_post_meta( $order_id, '_cb_delivery_method', $method );
        update_post_meta( $order_id, '_cb_delivery_label', $options[ $method ]['title'] );
        update_post_meta( $order_id, '_cb_delivery_fee', $options[ $method ]['fee'] );
    }
}, 10 );

/* -------------------------------------------------------------------------
 * 3. Branded checkout presentation (classic checkout on /new-checkout/ only)
 * ---------------------------------------------------------------------- */
add_action( 'wp_enqueue_scripts', function () {
    if ( ! cb_is_new_checkout_page() ) {
        return;
    }

    wp_register_style( 'cb-checkout-cards', false, array(), '2.2.0' );
    wp_enqueue_style( 'cb-checkout-cards' );

    $css = <<<'CB_CHECKOUT_CSS'
/* ---------- Brand tokens ---------- */
form.cb-checkout-enhanced {
  --cb-cream: #FFFAF4;
  --cb-paper: #FFFDFB;
  --cb-page: #FFF7F0;
  --cb-ink: #07384C;
  --cb-ink-hover: #173D5B;
  --cb-red: #D9252A;
  --cb-red-hover: #B91C22;
  --cb-pink: #B51A60;
  --cb-sand: #E4D9CF;
  --cb-muted: #566775;
  --cb-blush: #FFF0F3;
  --cb-radius: 14px;
  --cb-radius-sm: 8px;
  --cb-mono: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
  --cb-shadow: 0 1px 2px rgba(7, 56, 76, .04), 0 12px 32px rgba(7, 56, 76, .045);

  display: grid !important;
  grid-template-columns: minmax(0, 7fr) minmax(0, 5fr);
  column-gap: 28px;
  align-items: start;

  font-family: 'Nunito Sans', system-ui, -apple-system, 'Segoe UI', sans-serif;
  font-size: 14px;
  line-height: 1.5;
  color: var(--cb-ink);
}

/* Neutralise theme/Woo clearfix pseudo elements inside the grid form */
form.cb-checkout-enhanced::before,
form.cb-checkout-enhanced::after { content: none !important; display: none !important; }

form.cb-checkout-enhanced > .woocommerce-NoticeGroup,
form.cb-checkout-enhanced > .woocommerce-error,
form.cb-checkout-enhanced > .woocommerce-info,
form.cb-checkout-enhanced > .woocommerce-message { grid-column: 1 / -1; }

form.cb-checkout-enhanced > dialog.cb-phone-dialog { grid-column: 1 / -1; }

/* ---------- Two-column layout ---------- */
form.cb-checkout-enhanced #customer_details {
  grid-column: 1;
  min-width: 0;
  float: none;
  width: auto;
}
form.cb-checkout-enhanced #order_review {
  grid-column: 2;
  position: sticky;
  top: 24px;
  align-self: start;
  min-width: 0;
  float: none;
  width: auto;
  background: #fff;
  border: 1px solid var(--cb-sand);
  border-radius: var(--cb-radius);
  padding: 24px 26px;
  box-shadow: var(--cb-shadow);
}

form.cb-checkout-enhanced .col2-set::after { content: ""; display: table; clear: both; }
form.cb-checkout-enhanced .col2-set .col-1,
form.cb-checkout-enhanced .col2-set .col-2 { float: none; width: 100%; }
form.cb-checkout-enhanced .col2-set .col-2:empty { display: none; }

/* ---------- Cards ---------- */
form.cb-checkout-enhanced .woocommerce-billing-fields,
form.cb-checkout-enhanced .woocommerce-shipping-fields,
form.cb-checkout-enhanced .woocommerce-additional-fields,
form.cb-checkout-enhanced .cb-checkout-card {
  background: #fff;
  border: 1px solid var(--cb-sand);
  border-radius: var(--cb-radius);
  padding: 24px 26px;
  margin: 0 0 18px;
  box-sizing: border-box;
  box-shadow: var(--cb-shadow);
}

form.cb-checkout-enhanced #order_review { margin: 0; }

form.cb-checkout-enhanced .woocommerce-billing-fields > h3,
form.cb-checkout-enhanced .woocommerce-shipping-fields > h3,
form.cb-checkout-enhanced .woocommerce-additional-fields > h3,
form.cb-checkout-enhanced .cb-checkout-card > h3,
form.cb-checkout-enhanced #order_review_heading,
form.cb-checkout-enhanced #order_review h3.cb-payment-heading {
  margin: 0 0 18px;
  padding: 0;
  font-size: 15px;
  font-weight: 800;
  line-height: 1.3;
  letter-spacing: -0.015em;
  color: var(--cb-ink);
}

form.cb-checkout-enhanced #order_review_heading {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  margin: 0 0 4px;
}

form.cb-checkout-enhanced #order_review_heading .cb-count {
  flex: none;
  padding: 3px 10px;
  font-size: 11px;
  font-weight: 600;
  line-height: 1.4;
  letter-spacing: 0;
  color: var(--cb-muted);
  background: var(--cb-cream);
  border: 1px solid var(--cb-sand);
  border-radius: 999px;
}

/* ---------- Form fields ---------- */
form.cb-checkout-enhanced .woocommerce-billing-fields__field-wrapper,
form.cb-checkout-enhanced .woocommerce-shipping-fields__field-wrapper {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 16px 18px;
}

form.cb-checkout-enhanced .form-row {
  float: none;
  width: 100%;
  margin: 0;
  padding: 0;
}

form.cb-checkout-enhanced .form-row-wide,
form.cb-checkout-enhanced .form-row.notes { grid-column: 1 / -1; }

form.cb-checkout-enhanced .woocommerce-billing-fields__field-wrapper .cb-subheading {
  grid-column: 1 / -1;
  margin: 8px 0 0;
  font-size: 13px;
  font-weight: 800;
  line-height: 1.35;
  letter-spacing: -0.01em;
  color: var(--cb-ink);
}

form.cb-checkout-enhanced .form-row label {
  display: block;
  margin: 0 0 7px;
  font-size: 12px;
  font-weight: 600;
  line-height: 1.4;
  color: var(--cb-muted);
}

form.cb-checkout-enhanced .form-row .required {
  color: var(--cb-red);
  font-weight: 700;
  text-decoration: none;
  border: 0;
}

form.cb-checkout-enhanced .form-row .input-text,
form.cb-checkout-enhanced .form-row select,
form.cb-checkout-enhanced .form-row textarea {
  width: 100%;
  padding: 12px 14px;
  font-family: inherit;
  font-size: 13px;
  line-height: 1.45;
  color: var(--cb-ink);
  background: var(--cb-cream);
  border: 1px solid var(--cb-sand);
  border-radius: var(--cb-radius-sm);
  box-shadow: none;
  outline: none;
  transition: border-color .15s ease, box-shadow .15s ease, background .15s ease;
}

form.cb-checkout-enhanced .form-row .input-text:hover,
form.cb-checkout-enhanced .form-row select:hover,
form.cb-checkout-enhanced .form-row textarea:hover { border-color: #D6C7BA; }

form.cb-checkout-enhanced .form-row textarea {
  min-height: 96px;
  resize: vertical;
}

form.cb-checkout-enhanced .form-row .input-text::placeholder,
form.cb-checkout-enhanced .form-row textarea::placeholder { color: var(--cb-muted); opacity: .8; }

form.cb-checkout-enhanced .form-row .input-text:focus,
form.cb-checkout-enhanced .form-row select:focus,
form.cb-checkout-enhanced .form-row textarea:focus {
  background: #fff;
  border-color: var(--cb-ink);
  box-shadow: 0 0 0 3px rgba(7, 56, 76, .09);
}

/* SelectWoo / Select2 */
form.cb-checkout-enhanced .select2-container .select2-selection--single {
  height: auto;
  padding: 11px 13px;
  background: var(--cb-cream);
  border: 1px solid var(--cb-sand);
  border-radius: var(--cb-radius-sm);
}
form.cb-checkout-enhanced .select2-container--default .select2-selection--single .select2-selection__rendered {
  padding: 0;
  margin: 0 20px 0 0;
  line-height: 1.45;
  font-size: 13px;
  color: var(--cb-ink);
}
form.cb-checkout-enhanced .select2-container--default .select2-selection--single .select2-selection__arrow {
  top: 50%;
  right: 8px;
  transform: translateY(-50%);
}

/* ---------- Order review table ---------- */
form.cb-checkout-enhanced .woocommerce-checkout-review-order-table {
  width: 100%;
  margin: 0 0 18px;
  border: 0;
  border-collapse: collapse;
  font-size: 13px;
}
form.cb-checkout-enhanced .woocommerce-checkout-review-order-table thead { display: none; }

form.cb-checkout-enhanced .woocommerce-checkout-review-order-table tbody td {
  padding: 16px 0;
  border-bottom: 1px solid var(--cb-sand);
  vertical-align: top;
}
form.cb-checkout-enhanced .woocommerce-checkout-review-order-table tbody td.product-name {
  font-weight: 700;
  color: var(--cb-ink);
}
form.cb-checkout-enhanced .woocommerce-checkout-review-order-table tbody td.product-name a {
  color: inherit;
  font-weight: 700;
  text-decoration: none;
}
form.cb-checkout-enhanced .woocommerce-checkout-review-order-table tbody td.product-name .product-quantity {
  font-weight: 400;
  font-size: 12px;
  color: var(--cb-muted);
}
form.cb-checkout-enhanced .woocommerce-checkout-review-order-table tbody td.product-total {
  padding-left: 12px;
  text-align: right;
  font-family: var(--cb-mono);
  font-variant-numeric: tabular-nums;
  font-weight: 600;
  white-space: nowrap;
}

form.cb-checkout-enhanced .woocommerce-checkout-review-order-table tfoot th,
form.cb-checkout-enhanced .woocommerce-checkout-review-order-table tfoot td {
  padding: 9px 0;
  border: 0;
  font-size: 13px;
  vertical-align: top;
}
form.cb-checkout-enhanced .woocommerce-checkout-review-order-table tfoot th {
  text-align: left;
  font-weight: 400;
  color: var(--cb-muted);
}
form.cb-checkout-enhanced .woocommerce-checkout-review-order-table tfoot td {
  text-align: right;
  font-family: var(--cb-mono);
  font-variant-numeric: tabular-nums;
}
form.cb-checkout-enhanced .woocommerce-checkout-review-order-table tfoot .order-total th,
form.cb-checkout-enhanced .woocommerce-checkout-review-order-table tfoot .order-total td {
  padding-top: 16px;
  border-top: 1px solid var(--cb-sand);
  font-size: 18px;
  font-weight: 800;
  color: var(--cb-ink);
}
form.cb-checkout-enhanced .woocommerce-checkout-review-order-table tfoot .order-total td .amount { color: var(--cb-ink); }
form.cb-checkout-enhanced .woocommerce-checkout-review-order-table .amount,
form.cb-checkout-enhanced .woocommerce-checkout-review-order-table .woocommerce-Price-amount {
  font-variant-numeric: tabular-nums;
}

/* Delivery cost is charged as a fee, so any native shipping row is hidden. */
form.cb-checkout-enhanced .woocommerce-shipping-totals { display: none; }

/* ---------- Delivery section (server-rendered) ---------- */
form.cb-checkout-enhanced .cb-delivery-location-slot { margin-top: 4px; }
form.cb-checkout-enhanced .cb-delivery-location-slot #billing_address_1_field { margin-top: 14px; }

/* ---------- Shipping / delivery methods (radio cards) ---------- */
form.cb-checkout-enhanced #shipping_method,
form.cb-checkout-enhanced .woocommerce-shipping-methods {
  display: grid;
  gap: 10px;
  width: 100%;
  margin: 0;
  padding: 0;
  list-style: none;
  text-align: left;
}
form.cb-checkout-enhanced #shipping_method li,
form.cb-checkout-enhanced .woocommerce-shipping-methods li {
  display: flex;
  align-items: flex-start;
  gap: 12px;
  margin: 0;
  padding: 14px 16px;
  background: var(--cb-cream);
  border: 1px solid var(--cb-sand);
  border-radius: 10px;
  list-style: none;
  cursor: pointer;
  transition: border-color .15s ease, background .15s ease, box-shadow .15s ease;
}
form.cb-checkout-enhanced #shipping_method li:hover,
form.cb-checkout-enhanced .woocommerce-shipping-methods li:hover {
  border-color: var(--cb-ink);
  box-shadow: 0 4px 12px rgba(7, 56, 76, .05);
}
form.cb-checkout-enhanced #shipping_method li:has(input:checked),
form.cb-checkout-enhanced .woocommerce-shipping-methods li:has(input:checked) {
  border-color: var(--cb-ink);
  background: rgba(255, 240, 243, .7);
  box-shadow: inset 0 0 0 1px var(--cb-ink);
}
form.cb-checkout-enhanced #shipping_method li input,
form.cb-checkout-enhanced .woocommerce-shipping-methods li input {
  flex: none;
  margin: 3px 0 0;
  accent-color: var(--cb-red);
}
form.cb-checkout-enhanced #shipping_method li label,
form.cb-checkout-enhanced .woocommerce-shipping-methods li label {
  flex: 1;
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  justify-content: space-between;
  gap: 3px 10px;
  margin: 0;
  font-size: 13px;
  font-weight: 700;
  line-height: 1.4;
  color: var(--cb-ink);
  cursor: pointer;
}
form.cb-checkout-enhanced #shipping_method .cb-delivery-option__detail,
form.cb-checkout-enhanced #shipping_method li small,
form.cb-checkout-enhanced .woocommerce-shipping-methods .cb-delivery-option__detail,
form.cb-checkout-enhanced .woocommerce-shipping-methods li small {
  flex-basis: 100%;
  font-size: 11.5px;
  font-weight: 400;
  line-height: 1.45;
  color: var(--cb-muted);
}
form.cb-checkout-enhanced #shipping_method .cb-delivery-option__fee,
form.cb-checkout-enhanced #shipping_method li > .amount,
form.cb-checkout-enhanced .woocommerce-shipping-methods .cb-delivery-option__fee,
form.cb-checkout-enhanced .woocommerce-shipping-methods li > .amount {
  margin-left: auto;
  flex: none;
  padding-top: 1px;
  font-family: var(--cb-mono);
  font-size: 12px;
  font-weight: 700;
  color: var(--cb-ink);
  white-space: nowrap;
}
form.cb-checkout-enhanced #shipping_method li label .amount,
form.cb-checkout-enhanced .woocommerce-shipping-methods li label .amount {
  font-family: var(--cb-mono);
  font-size: 12px;
  font-weight: 700;
  white-space: nowrap;
}

/* ---------- Payment ---------- */
form.cb-checkout-enhanced #payment {
  margin: 20px 0 0;
  padding: 20px 0 0;
  background: transparent;
  border: 0;
  border-top: 1px solid var(--cb-sand);
  border-radius: 0;
}
form.cb-checkout-enhanced #payment h3.cb-payment-heading {
  display: flex;
  align-items: center;
  gap: 7px;
  margin: 0 0 14px;
  font-size: 15px;
  font-weight: 800;
  line-height: 1.3;
  letter-spacing: -0.015em;
  color: var(--cb-ink);
}
form.cb-checkout-enhanced #payment h3.cb-payment-heading svg { width: 15px; height: 15px; color: var(--cb-ink); }

form.cb-checkout-enhanced #payment ul.wc_payment_methods,
form.cb-checkout-enhanced #payment ul.payment_methods {
  display: grid;
  gap: 10px;
  margin: 0 0 18px;
  padding: 0;
  list-style: none;
}

form.cb-checkout-enhanced #payment ul.wc_payment_methods > li,
form.cb-checkout-enhanced #payment ul.payment_methods > li {
  margin: 0;
  padding: 14px 16px;
  background: var(--cb-cream);
  border: 1px solid var(--cb-sand);
  border-radius: 10px;
  list-style: none;
  transition: border-color .15s ease, background .15s ease, box-shadow .15s ease;
}
form.cb-checkout-enhanced #payment ul.wc_payment_methods > li:hover,
form.cb-checkout-enhanced #payment ul.payment_methods > li:hover {
  border-color: var(--cb-ink);
  box-shadow: 0 4px 12px rgba(7, 56, 76, .05);
}

form.cb-checkout-enhanced #payment ul.wc_payment_methods > li:has(input:checked),
form.cb-checkout-enhanced #payment ul.payment_methods > li:has(input:checked) {
  border-color: var(--cb-ink);
  background: var(--cb-blush);
  box-shadow: inset 0 0 0 1px var(--cb-ink);
}

form.cb-checkout-enhanced #payment ul.wc_payment_methods > li label,
form.cb-checkout-enhanced #payment ul.payment_methods > li label {
  display: inline-flex;
  align-items: center;
  gap: 9px;
  margin: 0;
  font-size: 13px;
  font-weight: 700;
  color: var(--cb-ink);
  cursor: pointer;
}
form.cb-checkout-enhanced #payment ul.wc_payment_methods > li input.input-radio,
form.cb-checkout-enhanced #payment ul.payment_methods > li input.input-radio {
  margin: 0;
  accent-color: var(--cb-red);
}

form.cb-checkout-enhanced #payment div.payment_box {
  position: static;
  margin: 12px 0 0;
  padding: 12px 14px;
  background: #fff;
  border: 1px solid var(--cb-sand);
  border-radius: 8px;
  font-size: 12px;
  line-height: 1.55;
  color: var(--cb-muted);
}
form.cb-checkout-enhanced #payment div.payment_box::before { display: none; }
form.cb-checkout-enhanced #payment div.payment_box p { margin: 0; font-size: 12px; }
form.cb-checkout-enhanced #payment div.payment_box strong { color: var(--cb-ink); }

/* ---------- Place order ---------- */
form.cb-checkout-enhanced #payment .form-row.place-order { margin: 0; padding: 0; }
form.cb-checkout-enhanced #place_order {
  width: 100%;
  float: none;
  margin: 0;
  padding: 16px 20px;
  font-family: inherit;
  font-size: 15px;
  font-weight: 700;
  line-height: 1.2;
  text-align: center;
  color: #fff !important;
  background: var(--cb-red) !important;
  border: 0 !important;
  border-radius: var(--cb-radius-sm);
  cursor: pointer;
  box-shadow: 0 8px 18px rgba(217, 37, 42, .18);
  transition: background .15s ease, transform .1s ease, box-shadow .15s ease;
}
form.cb-checkout-enhanced #place_order:hover {
  background: var(--cb-red-hover) !important;
  color: #fff !important;
  box-shadow: 0 10px 22px rgba(185, 28, 34, .24);
}
form.cb-checkout-enhanced #place_order:active { transform: translateY(1px); }
form.cb-checkout-enhanced #place_order:focus-visible {
  outline: 3px solid rgba(217, 37, 42, .35);
  outline-offset: 2px;
}

/* ---------- Shell, top bar & trust row (injected by JS) ---------- */
.woocommerce.cb-checkout-shell {
  padding: 28px 24px;
  background: #FFF7F0;
  border-radius: 18px;
}

.cb-checkout-topbar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  margin: 0 0 24px;
  font-family: 'Nunito Sans', system-ui, -apple-system, 'Segoe UI', sans-serif;
}
.cb-checkout-topbar .cb-back {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  font-size: 12.5px;
  font-weight: 700;
  color: #07384C;
  text-decoration: none;
}
.cb-checkout-topbar .cb-back:hover { text-decoration: underline; }
.cb-checkout-topbar .cb-back svg { width: 15px; height: 15px; }
.cb-checkout-topbar .cb-secure {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  padding: 6px 12px;
  font-size: 12px;
  font-weight: 500;
  color: #566775;
  background: #fff;
  border: 1px solid #E4D9CF;
  border-radius: 999px;
}
.cb-checkout-topbar .cb-secure svg { width: 14px; height: 14px; color: #07384C; }

form.cb-checkout-enhanced .cb-trust {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: center;
  gap: 8px 18px;
  margin-top: 18px;
  padding-top: 16px;
  border-top: 1px solid var(--cb-sand);
  font-size: 11px;
  color: var(--cb-muted);
}
form.cb-checkout-enhanced .cb-trust span { display: inline-flex; align-items: center; gap: 5px; }
form.cb-checkout-enhanced .cb-trust svg { width: 14px; height: 14px; color: var(--cb-ink); }

/* ---------- Phone / M-Pesa dialog ---------- */
form.cb-checkout-enhanced dialog.cb-phone-dialog {
  width: calc(100% - 32px);
  max-width: 460px;
  max-height: 90vh;
  overflow: auto;
  padding: 32px 24px 24px;
  color: var(--cb-ink);
  background: #fff;
  border: 1px solid var(--cb-sand);
  border-radius: 16px;
  box-shadow: 0 24px 70px rgba(7, 56, 76, .28);
}
form.cb-checkout-enhanced dialog.cb-phone-dialog::backdrop { background: rgba(7, 56, 76, .55); }
form.cb-checkout-enhanced dialog.cb-phone-dialog::before {
  content: "";
  position: absolute;
  inset: 0 0 auto;
  height: 7px;
  background: linear-gradient(90deg, var(--cb-pink), var(--cb-red));
}

form.cb-checkout-enhanced dialog.cb-phone-dialog .cb-phone-cancel {
  position: absolute;
  top: 12px;
  right: 14px;
  display: flex;
  align-items: center;
  justify-content: center;
  width: 32px;
  height: 32px;
  padding: 0;
  border: 0;
  border-radius: 50%;
  background: var(--cb-cream);
  color: var(--cb-ink);
  font-size: 24px;
  line-height: 1;
  cursor: pointer;
}

form.cb-checkout-enhanced dialog.cb-phone-dialog .cb-dialog-brand {
  display: flex;
  align-items: center;
  justify-content: center;
  min-height: 56px;
  border: 1px solid var(--cb-sand);
  border-radius: 12px;
  background: var(--cb-cream);
  color: var(--cb-ink);
  font-weight: 800;
  font-size: 20px;
  overflow: hidden;
}
form.cb-checkout-enhanced dialog.cb-phone-dialog .cb-dialog-brand img {
  display: block;
  width: 180px;
  height: 52px;
  max-width: 80%;
  max-height: 52px;
  object-fit: contain;
}

form.cb-checkout-enhanced dialog.cb-phone-dialog #cb-phone-title {
  font-size: 20px;
  line-height: 1.3;
  text-align: center;
  margin: 16px 0;
  font-weight: 800;
}

form.cb-checkout-enhanced dialog.cb-phone-dialog .cb-dialog-total {
  padding: 14px 12px;
  margin: 0 0 18px;
  border: 1px solid var(--cb-sand);
  border-radius: 12px;
  text-align: center;
  background: var(--cb-blush);
}
form.cb-checkout-enhanced dialog.cb-phone-dialog .cb-dialog-total span {
  display: block;
  color: var(--cb-pink);
  font-size: 12px;
  line-height: 1.4;
  font-weight: 800;
  letter-spacing: .02em;
}
form.cb-checkout-enhanced dialog.cb-phone-dialog .cb-dialog-total strong {
  display: block;
  color: var(--cb-ink);
  font-size: 26px;
  line-height: 1.3;
  margin-top: 4px;
  font-family: var(--cb-mono);
}

form.cb-checkout-enhanced dialog.cb-phone-dialog #billing_phone_field {
  display: block;
  width: 100%;
  float: none;
  margin: 0;
  padding: 0;
}
form.cb-checkout-enhanced dialog.cb-phone-dialog #billing_phone_field label {
  display: block;
  text-align: center;
  font-size: 12px;
  font-weight: 700;
  line-height: 1.5;
  margin: 0 0 8px;
  color: var(--cb-muted);
}

form.cb-checkout-enhanced dialog.cb-phone-dialog .cb-phone-input-wrap {
  display: flex;
  align-items: center;
  overflow: hidden;
  border: 1px solid var(--cb-sand);
  border-radius: var(--cb-radius-sm);
  background: var(--cb-cream);
}
form.cb-checkout-enhanced dialog.cb-phone-dialog .cb-phone-prefix {
  padding: 12px 10px;
  color: var(--cb-ink);
  font-size: 14px;
  font-weight: 700;
  background: #fff;
  border-right: 1px solid var(--cb-sand);
  align-self: stretch;
  display: flex;
  align-items: center;
}
form.cb-checkout-enhanced dialog.cb-phone-dialog input#billing_phone {
  min-width: 0;
  width: 100%;
  border: 0 !important;
  background: transparent !important;
  box-shadow: none !important;
  font-size: 16px;
  padding: 12px 10px;
  border-radius: 0;
}
form.cb-checkout-enhanced dialog.cb-phone-dialog .cb-phone-guidance {
  font-size: 11px;
  line-height: 1.5;
  color: var(--cb-muted);
  margin: 10px 0;
}
form.cb-checkout-enhanced dialog.cb-phone-dialog .cb-phone-error {
  color: var(--cb-red-hover);
  font-size: 12px;
  margin: 8px 0 0;
}
form.cb-checkout-enhanced dialog.cb-phone-dialog .cb-phone-actions { display: block; margin-top: 14px; }
form.cb-checkout-enhanced dialog.cb-phone-dialog button.cb-phone-proceed {
  width: 100%;
  display: block;
  background: var(--cb-red) !important;
  border: 0;
  border-radius: var(--cb-radius-sm) !important;
  color: #fff !important;
  font-size: 15px;
  font-weight: 700;
  padding: 14px 12px;
  cursor: pointer;
}
form.cb-checkout-enhanced dialog.cb-phone-dialog button.cb-phone-proceed:hover { background: var(--cb-red-hover) !important; }
form.cb-checkout-enhanced dialog.cb-phone-dialog button.cb-phone-proceed:disabled { opacity: .6; cursor: wait; }

/* ---------- Responsive ---------- */
@media (max-width: 991px) {
  form.cb-checkout-enhanced { grid-template-columns: 1fr; row-gap: 22px; }
  form.cb-checkout-enhanced #customer_details,
  form.cb-checkout-enhanced #order_review { grid-column: 1; grid-row: auto; }
  form.cb-checkout-enhanced #order_review { position: static; top: auto; }
}

@media (max-width: 600px) {
  .woocommerce.cb-checkout-shell { padding: 20px 14px; border-radius: 14px; }
  .cb-checkout-topbar { margin-bottom: 18px; }

  form.cb-checkout-enhanced .woocommerce-billing-fields,
  form.cb-checkout-enhanced .woocommerce-shipping-fields,
  form.cb-checkout-enhanced .woocommerce-additional-fields,
  form.cb-checkout-enhanced .cb-checkout-card,
  form.cb-checkout-enhanced #order_review { padding: 20px; }

  form.cb-checkout-enhanced .woocommerce-billing-fields__field-wrapper,
  form.cb-checkout-enhanced .woocommerce-shipping-fields__field-wrapper {
    grid-template-columns: 1fr;
    gap: 15px;
  }

  form.cb-checkout-enhanced #shipping_method li,
  form.cb-checkout-enhanced .woocommerce-shipping-methods li,
  form.cb-checkout-enhanced #payment ul.wc_payment_methods > li,
  form.cb-checkout-enhanced #payment ul.payment_methods > li { padding: 13px 14px; }

  form.cb-checkout-enhanced #place_order { font-size: 14px; padding: 15px 16px; }
  form.cb-checkout-enhanced dialog.cb-phone-dialog { padding: 28px 18px 18px; }
}
CB_CHECKOUT_CSS;

    wp_add_inline_style( 'cb-checkout-cards', $css );

    wp_register_script( 'cb-checkout-phone-dialog', false, array( 'jquery', 'wc-checkout' ), '2.2.0', true );
    wp_enqueue_script( 'cb-checkout-phone-dialog' );

    $script = <<<'CB_CHECKOUT_DIALOG_JS'
jQuery(function ($) {
 'use strict';
 var form = document.querySelector('form.checkout.woocommerce-checkout');
 if (!form || typeof HTMLDialogElement === 'undefined' || !HTMLDialogElement.prototype.showModal ||
     form.dataset.cbDialogReady === 'true') return;
 var phoneField = form.querySelector('#billing_phone_field'), phone = form.querySelector('#billing_phone');
 if (!phoneField || !phone) return;

 // Presentational shell & top bar (kept outside the checkout grid).
 var wooWrap = form.closest('.woocommerce') || form.parentNode;
 if (wooWrap) {
   wooWrap.classList.add('cb-checkout-shell');
   if (!wooWrap.querySelector('.cb-checkout-topbar')) {
     var topbar = document.createElement('div');
     topbar.className = 'cb-checkout-topbar';
     topbar.innerHTML = '<a class="cb-back" href="/shop/"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5"/><path d="M12 19l-7-7 7-7"/></svg>Back to Shop</a><div class="cb-secure"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>1-Step Kenyan Express Checkout · No Account Required</div>';
     wooWrap.insertBefore(topbar, form);
   }
 }

 var dialog = document.createElement('dialog');
 dialog.className = 'cb-phone-dialog';
 dialog.setAttribute('aria-labelledby', 'cb-phone-title');
 dialog.innerHTML = "<button type=\"button\" class=\"cb-phone-cancel\" aria-label=\"Close\">×</button><div class=\"cb-dialog-brand\">Cute Baby</div><h2 id=\"cb-phone-title\">Helloo......</h2><div class=\"cb-dialog-total\"><span>YOUR BABY'S BILL IS 💝</span><strong class=\"cb-dialog-total-value\"></strong></div><div class=\"cb-phone-slot\"></div><p class=\"cb-phone-guidance\">Approve the M-Pesa prompt once on your phone, then wait for confirmation.</p><p class=\"cb-phone-error\" role=\"alert\"></p><div class=\"cb-phone-actions\"><button type=\"button\" class=\"button alt cb-phone-proceed\">Send M-Pesa Prompt</button></div>";
 form.appendChild(dialog);
 dialog.querySelector('.cb-phone-slot').appendChild(phoneField);

 var phoneLabel = phoneField.querySelector('label');
 if (phoneLabel) phoneLabel.textContent = "Mama / Papa's Safaricom Number *";

 // Wrap only the input so the label sits above the +254 field.
 var inputWrap = document.createElement('div');
 inputWrap.className = 'cb-phone-input-wrap';
 phone.parentNode.insertBefore(inputWrap, phone);
 inputWrap.appendChild(phone);

 var visualPrefix = document.createElement('span');
 visualPrefix.className = 'cb-phone-prefix'; visualPrefix.textContent = '+254'; visualPrefix.setAttribute('aria-hidden', 'true');
 inputWrap.insertBefore(visualPrefix, phone);
 // Prefix is decorative. Never concatenate it onto the canonical input.
 phone.placeholder = '07XXXXXXXX';

 var brandImage = document.createElement('img');
 brandImage.src = 'https://cutebabyshop.co.ke/wp-content/uploads/2026/10/WhatsApp-Image-2026-10-17-at-10.20.06-AM-1-1.jpeg';
 brandImage.alt = 'Cute Baby';
 dialog.querySelector('.cb-dialog-brand').replaceChildren(brandImage);

 function refreshDialogTotal() {
   var amount = form.querySelector('.order-total .woocommerce-Price-amount, .order-total .amount');
   dialog.querySelector('.cb-dialog-total-value').textContent = amount ? amount.textContent.trim() : 'See order total below';
 }

 var proceed = dialog.querySelector('.cb-phone-proceed'), error = dialog.querySelector('.cb-phone-error');
 var state = 'idle', armed = false, returnFocus = null;
 form.dataset.cbDialogReady = 'true';
 form.classList.add('cb-checkout-enhanced');

 // Marker so the server only enforces the option when the enhanced UI ran.
 if (!form.querySelector('input[name="cb_checkout_enhanced"]')) {
   var enhancedMarker = document.createElement('input');
   enhancedMarker.type = 'hidden';
   enhancedMarker.name = 'cb_checkout_enhanced';
   enhancedMarker.value = '1';
   form.appendChild(enhancedMarker);
 }

 // The delivery section is printed server-side; move the address field into it.
 function moveDeliveryAddress() {
   var slot = form.querySelector('.cb-delivery-location-slot');
   var addressField = form.querySelector('#billing_address_1_field');
   if (slot && addressField && addressField.parentNode !== slot) slot.appendChild(addressField);
 }

 function layout() {
   var billing = form.querySelector('.woocommerce-billing-fields');
   if (billing) {
     billing.classList.add('cb-checkout-card');
     var title = billing.querySelector('h3');
     if (title) title.textContent = '1. Your Contact Details';
   }

   moveDeliveryAddress();

   var review = form.querySelector('#order_review');
   if (!review) return;
   review.classList.add('cb-checkout-card');

   var heading = form.querySelector('#order_review_heading');
   if (heading) {
     if (heading.parentNode !== review) review.insertBefore(heading, review.firstChild);
     heading.hidden = false;
     var items = review.querySelectorAll('.woocommerce-checkout-review-order-table tbody .cart_item');
     var count = items.length + (items.length === 1 ? ' item' : ' items');
     heading.textContent = 'Order Summary ';
     var badge = document.createElement('span');
     badge.className = 'cb-count';
     badge.textContent = count;
     heading.appendChild(badge);
   }

   var payment = review.querySelector('#payment');
   if (payment) {
     payment.classList.add('cb-payment-card');
     if (!payment.querySelector('.cb-payment-heading')) {
       var ph = document.createElement('h3');
       ph.className = 'cb-payment-heading';
       ph.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>3. Payment Method';
       payment.prepend(ph);
     }
   }

   if (!review.querySelector('.cb-trust')) {
     var trust = document.createElement('div');
     trust.className = 'cb-trust';
     trust.innerHTML = '<span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21s-7-6.2-7-11a7 7 0 0 1 14 0c0 4.8-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/></svg>Agro House &amp; Rongai Pickup</span><span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 10l1.5-5h13L20 10"/><path d="M4 10h16v10H4z"/><path d="M9 20v-5h6v5"/></svg>Trusted Kenya Store</span>';
     review.appendChild(trust);
   }

   // Keep Woo's real button, terms, nonce and hooks; do not clone any controls.
   var button = form.querySelector('#place_order');
   if (button) { button.textContent = 'Place order'; button.value = 'Place order'; }
 }

 function close() {
   if (dialog.open) dialog.close();
   if (state !== 'submitting') state = 'idle';
   if (returnFocus && returnFocus.isConnected) returnFocus.focus();
 }

 function open() {
   if (state === 'submitting' || form.classList.contains('processing')) return;
   error.textContent = '';
   refreshDialogTotal();
   returnFocus = document.activeElement;
   state = 'dialog';
   if (!dialog.open) dialog.showModal();
   phone.focus();
 }

 // Woo's own pre-submit gate runs before order creation/payment AJAX.
 // The first submit only opens the dialog. Only Proceed arms one native submit.
 $(form).on('checkout_place_order.cbPhone', function () {
   var method = form.querySelector('input[name="payment_method"]:checked');
   if (!method || method.value !== 'cutebaby_payhero') return true;
   if (armed && state === 'dialog') { armed = false; state = 'submitting'; return true; }
   open();
   return false;
 });

 proceed.addEventListener('click', function () {
   if (state !== 'dialog' || proceed.disabled || form.classList.contains('processing') || form.querySelector('.blockUI')) return;
   // Match CheckoutInput::phone normalization; server remains authoritative.
   var value = phone.value.trim().replace(/[\s()-]/g, '');
   if (/^0[17][0-9]{8}$/.test(value)) value = '254' + value.slice(1);
   if (value.indexOf('+254') === 0) value = value.slice(1);
   if (!/^254[17][0-9]{8}$/.test(value)) {
     error.textContent = 'Enter a valid Kenyan M-Pesa number, such as 07XXXXXXXX or 01XXXXXXXX.';
     phone.setAttribute('aria-invalid', 'true'); phone.focus(); return;
   }
   phone.removeAttribute('aria-invalid');
   // Do not trigger update_checkout/change here: it could race this submission.
   phone.value = value;
   proceed.disabled = true;
   armed = true;
   dialog.close();
   $(form).trigger('submit');
   // If another native pre-submit validation vetoed it, no request is in flight.
   if (!form.classList.contains('processing')) { state = 'idle'; proceed.disabled = false; armed = false; }
 });

 dialog.querySelector('.cb-phone-cancel').addEventListener('click', close);
 dialog.addEventListener('cancel', function (event) { event.preventDefault(); close(); });
 dialog.addEventListener('keydown', function (event) {
   if (event.key === 'Escape') { event.preventDefault(); close(); return; }
   // Enter inside phone dialog is equivalent to Proceed, never an implicit form submit.
   if (event.key === 'Enter' && event.target === phone) { event.preventDefault(); proceed.click(); }
 });

 // Recalculate the delivery fee whenever the customer switches option.
 $(form).on('change.cbDelivery', 'input[name="cb_delivery_method"]', function () {
   $(document.body).trigger('update_checkout');
 });

 $(document.body).on('updated_checkout.cbPhone', function () { layout(); refreshDialogTotal(); });
 $(document.body).on('checkout_error.cbPhone', function () {
   armed = false; state = 'idle'; proceed.disabled = false;
   // Expose the canonical invalid field if a server phone error must be corrected.
   if (phoneField.classList.contains('woocommerce-invalid')) open();
 });

 window.addEventListener('pageshow', function (event) {
   if (event.persisted) { armed = false; state = 'idle'; proceed.disabled = false; }
 });

 layout();
});
CB_CHECKOUT_DIALOG_JS;

    wp_add_inline_script( 'cb-checkout-phone-dialog', $script );
}, 40 );
