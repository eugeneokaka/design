<?php
/**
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
 * True for the /new-checkout/ page (published path or editor preview).
 *
 * Comparing the request path (with a preview fallback) instead of only
 * is_page() keeps every hook below scoped to this single page and
 * automatically excludes checkout endpoints such as
 * /new-checkout/order-pay/ and /new-checkout/order-received/.
 *
 * @return bool
 */
if ( ! function_exists( 'cb_is_new_checkout_page' ) ) {
    function cb_is_new_checkout_page() {
        if ( ! function_exists( 'home_url' ) || ! function_exists( 'wp_parse_url' ) || ! function_exists( 'untrailingslashit' ) ) {
            return false;
        }

        $is_new_checkout = false;

        // Published page at the exact /new-checkout/ URL.
        $target  = wp_parse_url( home_url( '/new-checkout/' ), PHP_URL_PATH );
        $request = isset( $_SERVER['REQUEST_URI'] )
            ? wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH )
            : '';

        if ( ! empty( $target ) && ! empty( $request ) && untrailingslashit( $request ) === untrailingslashit( $target ) ) {
            $is_new_checkout = true;
        }

        // Draft/editor preview may resolve to /?page_id=… instead of the slug.
        if ( ! $is_new_checkout && function_exists( 'is_page' ) && is_page( 'new-checkout' ) ) {
            $is_new_checkout = true;
        }

        if ( ! $is_new_checkout && ( is_preview() || isset( $_GET['preview'] ) ) ) {
            $preview_id = 0;
            if ( isset( $_GET['preview_id'] ) ) {
                $preview_id = absint( wp_unslash( $_GET['preview_id'] ) );
            } elseif ( isset( $_GET['page_id'] ) ) {
                $preview_id = absint( wp_unslash( $_GET['page_id'] ) );
            }

            if ( $preview_id && function_exists( 'get_post' ) ) {
                $preview_page = get_post( $preview_id );
                if ( $preview_page && ! empty( $preview_page->post_name ) && 0 === strpos( $preview_page->post_name, 'new-checkout' ) ) {
                    $is_new_checkout = true;
                }
            }
        }

        if ( ! $is_new_checkout ) {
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

// Mark the document so the presentation CSS applies even before (or without) JS.
add_filter( 'body_class', function ( $classes ) {
    if ( cb_is_new_checkout_page() ) {
        $classes[] = 'cb-new-checkout';
    }
    return $classes;
} );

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

    // Address is moved into the delivery card by the layout JS.
    $fields['billing']['billing_address_1']['label']       = 'Building / street / estate / upcountry town';
    $fields['billing']['billing_address_1']['placeholder'] = 'e.g. Kimathi Street, Eagle House 2nd Flr / Kilimani Wood Ave';
    $fields['billing']['billing_address_1']['required']    = true;
    $fields['billing']['billing_address_1']['priority']    = 35;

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
 * 2. Branded checkout presentation (classic checkout on /new-checkout/ only)
 * ---------------------------------------------------------------------- */
add_action( 'wp_enqueue_scripts', function () {
    if ( ! cb_is_new_checkout_page() ) {
        return;
    }

    wp_register_style( 'cb-checkout-cards', false, array(), '2.3.0' );
    wp_enqueue_style( 'cb-checkout-cards' );

    // A draft/preview page is not the configured checkout page yet, so
    // WooCommerce can skip its checkout script. Enqueue it so the classic
    // checkout (AJAX, payment methods, submit events) still behaves normally.
    if ( wp_script_is( 'wc-checkout', 'registered' ) ) {
        wp_enqueue_script( 'wc-checkout' );
    }

    $css = <<<'CB_CHECKOUT_CSS'
/* ---------- Brand tokens ---------- */
body.cb-new-checkout form.checkout.woocommerce-checkout {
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
  width: 100%;
  max-width: 100%;

  font-family: 'Nunito Sans', system-ui, -apple-system, 'Segoe UI', sans-serif;
  font-size: 14px;
  line-height: 1.5;
  color: var(--cb-ink);
}

/* Neutralise theme/Woo clearfix pseudo elements inside the grid form */
body.cb-new-checkout form.checkout.woocommerce-checkout::before,
body.cb-new-checkout form.checkout.woocommerce-checkout::after { content: none !important; display: none !important; }

body.cb-new-checkout form.checkout.woocommerce-checkout > .woocommerce-NoticeGroup,
body.cb-new-checkout form.checkout.woocommerce-checkout > .woocommerce-error,
body.cb-new-checkout form.checkout.woocommerce-checkout > .woocommerce-info,
body.cb-new-checkout form.checkout.woocommerce-checkout > .woocommerce-message { grid-column: 1 / -1; }

body.cb-new-checkout form.checkout.woocommerce-checkout > dialog.cb-phone-dialog { grid-column: 1 / -1; }

/* ---------- Two-column layout ---------- */
body.cb-new-checkout form.checkout.woocommerce-checkout #customer_details {
  grid-column: 1;
  min-width: 0;
  float: none;
  width: auto;
}
body.cb-new-checkout form.checkout.woocommerce-checkout #order_review {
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

body.cb-new-checkout form.checkout.woocommerce-checkout .col2-set::after { content: ""; display: table; clear: both; }
body.cb-new-checkout form.checkout.woocommerce-checkout .col2-set .col-1,
body.cb-new-checkout form.checkout.woocommerce-checkout .col2-set .col-2 { float: none; width: 100%; }
body.cb-new-checkout form.checkout.woocommerce-checkout .col2-set .col-2:empty { display: none; }

/* ---------- Cards ---------- */
body.cb-new-checkout form.checkout.woocommerce-checkout .woocommerce-billing-fields,
body.cb-new-checkout form.checkout.woocommerce-checkout .woocommerce-shipping-fields,
body.cb-new-checkout form.checkout.woocommerce-checkout .woocommerce-additional-fields,
body.cb-new-checkout form.checkout.woocommerce-checkout .cb-checkout-card {
  background: #fff;
  border: 1px solid var(--cb-sand);
  border-radius: var(--cb-radius);
  padding: 24px 26px;
  margin: 0 0 18px;
  box-sizing: border-box;
  box-shadow: var(--cb-shadow);
}

body.cb-new-checkout form.checkout.woocommerce-checkout #order_review { margin: 0; }

/* Hide wrappers WooCommerce leaves behind once their contents are moved. */
body.cb-new-checkout form.checkout.woocommerce-checkout .woocommerce-shipping-fields:not(:has(.form-row)):not(:has(#shipping_method)),
body.cb-new-checkout form.checkout.woocommerce-checkout .woocommerce-additional-fields:not(:has(.form-row)):not(:has(#shipping_method)) {
  display: none !important;
}

body.cb-new-checkout form.checkout.woocommerce-checkout .cb-delivery-card #billing_city_field {
  margin: 0 0 14px;
}

body.cb-new-checkout form.checkout.woocommerce-checkout .cb-delivery-card #billing_address_1_field {
  margin-top: 14px;
}

body.cb-new-checkout form.checkout.woocommerce-checkout .woocommerce-shipping-totals .cb-ship-fee {
  margin-left: 8px;
  font-weight: 800;
}

body.cb-new-checkout form.checkout.woocommerce-checkout .woocommerce-billing-fields > h3,
body.cb-new-checkout form.checkout.woocommerce-checkout .woocommerce-shipping-fields > h3,
body.cb-new-checkout form.checkout.woocommerce-checkout .woocommerce-additional-fields > h3,
body.cb-new-checkout form.checkout.woocommerce-checkout .cb-delivery-card > h3,
body.cb-new-checkout form.checkout.woocommerce-checkout #order_review_heading,
body.cb-new-checkout form.checkout.woocommerce-checkout #order_review h3.cb-payment-heading {
  margin: 0 0 18px;
  padding: 0;
  font-size: 15px;
  font-weight: 800;
  line-height: 1.3;
  letter-spacing: -0.015em;
  color: var(--cb-ink);
}

body.cb-new-checkout form.checkout.woocommerce-checkout #order_review_heading {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  margin: 0 0 4px;
}

body.cb-new-checkout form.checkout.woocommerce-checkout #order_review_heading .cb-count {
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
body.cb-new-checkout form.checkout.woocommerce-checkout .woocommerce-billing-fields__field-wrapper,
body.cb-new-checkout form.checkout.woocommerce-checkout .woocommerce-shipping-fields__field-wrapper {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 16px 18px;
}

body.cb-new-checkout form.checkout.woocommerce-checkout .form-row {
  float: none;
  width: 100%;
  margin: 0;
  padding: 0;
}

body.cb-new-checkout form.checkout.woocommerce-checkout .form-row-wide,
body.cb-new-checkout form.checkout.woocommerce-checkout .form-row.notes { grid-column: 1 / -1; }

body.cb-new-checkout form.checkout.woocommerce-checkout .woocommerce-billing-fields__field-wrapper .cb-subheading {
  grid-column: 1 / -1;
  margin: 8px 0 0;
  font-size: 13px;
  font-weight: 800;
  line-height: 1.35;
  letter-spacing: -0.01em;
  color: var(--cb-ink);
}

body.cb-new-checkout form.checkout.woocommerce-checkout .form-row label {
  display: block;
  margin: 0 0 7px;
  font-size: 12px;
  font-weight: 600;
  line-height: 1.4;
  color: var(--cb-muted);
}

body.cb-new-checkout form.checkout.woocommerce-checkout .form-row .required {
  color: var(--cb-red);
  font-weight: 700;
  text-decoration: none;
  border: 0;
}

body.cb-new-checkout form.checkout.woocommerce-checkout .form-row .input-text,
body.cb-new-checkout form.checkout.woocommerce-checkout .form-row select,
body.cb-new-checkout form.checkout.woocommerce-checkout .form-row textarea {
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

body.cb-new-checkout form.checkout.woocommerce-checkout .form-row .input-text:hover,
body.cb-new-checkout form.checkout.woocommerce-checkout .form-row select:hover,
body.cb-new-checkout form.checkout.woocommerce-checkout .form-row textarea:hover { border-color: #D6C7BA; }

body.cb-new-checkout form.checkout.woocommerce-checkout .form-row textarea {
  min-height: 96px;
  resize: vertical;
}

body.cb-new-checkout form.checkout.woocommerce-checkout .form-row .input-text::placeholder,
body.cb-new-checkout form.checkout.woocommerce-checkout .form-row textarea::placeholder { color: var(--cb-muted); opacity: .8; }

body.cb-new-checkout form.checkout.woocommerce-checkout .form-row .input-text:focus,
body.cb-new-checkout form.checkout.woocommerce-checkout .form-row select:focus,
body.cb-new-checkout form.checkout.woocommerce-checkout .form-row textarea:focus {
  background: #fff;
  border-color: var(--cb-ink);
  box-shadow: 0 0 0 3px rgba(7, 56, 76, .09);
}

/* SelectWoo / Select2 */
body.cb-new-checkout form.checkout.woocommerce-checkout .select2-container .select2-selection--single {
  height: auto;
  padding: 11px 13px;
  background: var(--cb-cream);
  border: 1px solid var(--cb-sand);
  border-radius: var(--cb-radius-sm);
}
body.cb-new-checkout form.checkout.woocommerce-checkout .select2-container--default .select2-selection--single .select2-selection__rendered {
  padding: 0;
  margin: 0 20px 0 0;
  line-height: 1.45;
  font-size: 13px;
  color: var(--cb-ink);
}
body.cb-new-checkout form.checkout.woocommerce-checkout .select2-container--default .select2-selection--single .select2-selection__arrow {
  top: 50%;
  right: 8px;
  transform: translateY(-50%);
}

/* ---------- Order review table ---------- */
body.cb-new-checkout form.checkout.woocommerce-checkout .woocommerce-checkout-review-order-table {
  width: 100%;
  margin: 0 0 18px;
  border: 0;
  border-collapse: collapse;
  font-size: 13px;
}
body.cb-new-checkout form.checkout.woocommerce-checkout .woocommerce-checkout-review-order-table thead { display: none; }

body.cb-new-checkout form.checkout.woocommerce-checkout .woocommerce-checkout-review-order-table tbody td {
  padding: 16px 0;
  border-bottom: 1px solid var(--cb-sand);
  vertical-align: top;
}
body.cb-new-checkout form.checkout.woocommerce-checkout .woocommerce-checkout-review-order-table tbody td.product-name {
  font-weight: 700;
  color: var(--cb-ink);
}
body.cb-new-checkout form.checkout.woocommerce-checkout .woocommerce-checkout-review-order-table tbody td.product-name a {
  color: inherit;
  font-weight: 700;
  text-decoration: none;
}
body.cb-new-checkout form.checkout.woocommerce-checkout .woocommerce-checkout-review-order-table tbody td.product-name .product-quantity {
  font-weight: 400;
  font-size: 12px;
  color: var(--cb-muted);
}
body.cb-new-checkout form.checkout.woocommerce-checkout .woocommerce-checkout-review-order-table tbody td.product-total {
  padding-left: 12px;
  text-align: right;
  font-family: var(--cb-mono);
  font-variant-numeric: tabular-nums;
  font-weight: 600;
  white-space: nowrap;
}

body.cb-new-checkout form.checkout.woocommerce-checkout .woocommerce-checkout-review-order-table tfoot th,
body.cb-new-checkout form.checkout.woocommerce-checkout .woocommerce-checkout-review-order-table tfoot td {
  padding: 9px 0;
  border: 0;
  font-size: 13px;
  vertical-align: top;
}
body.cb-new-checkout form.checkout.woocommerce-checkout .woocommerce-checkout-review-order-table tfoot th {
  text-align: left;
  font-weight: 400;
  color: var(--cb-muted);
}
body.cb-new-checkout form.checkout.woocommerce-checkout .woocommerce-checkout-review-order-table tfoot td {
  text-align: right;
  font-family: var(--cb-mono);
  font-variant-numeric: tabular-nums;
}
body.cb-new-checkout form.checkout.woocommerce-checkout .woocommerce-checkout-review-order-table tfoot .order-total th,
body.cb-new-checkout form.checkout.woocommerce-checkout .woocommerce-checkout-review-order-table tfoot .order-total td {
  padding-top: 16px;
  border-top: 1px solid var(--cb-sand);
  font-size: 18px;
  font-weight: 800;
  color: var(--cb-ink);
}
body.cb-new-checkout form.checkout.woocommerce-checkout .woocommerce-checkout-review-order-table tfoot .order-total td .amount { color: var(--cb-ink); }
body.cb-new-checkout form.checkout.woocommerce-checkout .woocommerce-checkout-review-order-table .amount,
body.cb-new-checkout form.checkout.woocommerce-checkout .woocommerce-checkout-review-order-table .woocommerce-Price-amount {
  font-variant-numeric: tabular-nums;
}

/* ---------- Shipping / delivery methods (radio cards) ---------- */
body.cb-new-checkout form.checkout.woocommerce-checkout #shipping_method,
body.cb-new-checkout form.checkout.woocommerce-checkout .woocommerce-shipping-methods {
  display: grid;
  gap: 10px;
  width: 100%;
  margin: 0;
  padding: 0;
  list-style: none;
  text-align: left;
  font-family: 'Nunito Sans', system-ui, -apple-system, 'Segoe UI', sans-serif;
  font-variant-numeric: normal;
}
body.cb-new-checkout form.checkout.woocommerce-checkout #shipping_method li,
body.cb-new-checkout form.checkout.woocommerce-checkout .woocommerce-shipping-methods li {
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
body.cb-new-checkout form.checkout.woocommerce-checkout #shipping_method li:hover,
body.cb-new-checkout form.checkout.woocommerce-checkout .woocommerce-shipping-methods li:hover {
  border-color: var(--cb-ink);
  box-shadow: 0 4px 12px rgba(7, 56, 76, .05);
}
body.cb-new-checkout form.checkout.woocommerce-checkout #shipping_method li:has(input:checked),
body.cb-new-checkout form.checkout.woocommerce-checkout .woocommerce-shipping-methods li:has(input:checked) {
  border-color: var(--cb-ink);
  background: rgba(255, 240, 243, .7);
  box-shadow: inset 0 0 0 1px var(--cb-ink);
}
body.cb-new-checkout form.checkout.woocommerce-checkout #shipping_method li input,
body.cb-new-checkout form.checkout.woocommerce-checkout .woocommerce-shipping-methods li input {
  flex: none;
  margin: 3px 0 0;
  accent-color: var(--cb-red);
}
body.cb-new-checkout form.checkout.woocommerce-checkout #shipping_method li label,
body.cb-new-checkout form.checkout.woocommerce-checkout .woocommerce-shipping-methods li label {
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
body.cb-new-checkout form.checkout.woocommerce-checkout #shipping_method .cb-delivery-option__detail,
body.cb-new-checkout form.checkout.woocommerce-checkout #shipping_method li small,
body.cb-new-checkout form.checkout.woocommerce-checkout .woocommerce-shipping-methods .cb-delivery-option__detail,
body.cb-new-checkout form.checkout.woocommerce-checkout .woocommerce-shipping-methods li small {
  flex-basis: 100%;
  font-size: 11.5px;
  font-weight: 400;
  line-height: 1.45;
  color: var(--cb-muted);
}
body.cb-new-checkout form.checkout.woocommerce-checkout #shipping_method .cb-delivery-option__fee,
body.cb-new-checkout form.checkout.woocommerce-checkout #shipping_method li > .amount,
body.cb-new-checkout form.checkout.woocommerce-checkout .woocommerce-shipping-methods .cb-delivery-option__fee,
body.cb-new-checkout form.checkout.woocommerce-checkout .woocommerce-shipping-methods li > .amount {
  margin-left: auto;
  flex: none;
  padding-top: 1px;
  font-family: var(--cb-mono);
  font-size: 12px;
  font-weight: 700;
  color: var(--cb-ink);
  white-space: nowrap;
}
body.cb-new-checkout form.checkout.woocommerce-checkout #shipping_method li label .amount,
body.cb-new-checkout form.checkout.woocommerce-checkout .woocommerce-shipping-methods li label .amount {
  font-family: var(--cb-mono);
  font-size: 12px;
  font-weight: 700;
  white-space: nowrap;
}

/* ---------- Payment ---------- */
body.cb-new-checkout form.checkout.woocommerce-checkout #payment {
  margin: 20px 0 0;
  padding: 20px 0 0;
  background: transparent;
  border: 0;
  border-top: 1px solid var(--cb-sand);
  border-radius: 0;
}
body.cb-new-checkout form.checkout.woocommerce-checkout #payment h3.cb-payment-heading {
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
body.cb-new-checkout form.checkout.woocommerce-checkout #payment h3.cb-payment-heading svg { width: 15px; height: 15px; color: var(--cb-ink); }

body.cb-new-checkout form.checkout.woocommerce-checkout #payment ul.wc_payment_methods,
body.cb-new-checkout form.checkout.woocommerce-checkout #payment ul.payment_methods {
  display: grid;
  gap: 10px;
  margin: 0 0 18px;
  padding: 0;
  list-style: none;
}

body.cb-new-checkout form.checkout.woocommerce-checkout #payment ul.wc_payment_methods > li,
body.cb-new-checkout form.checkout.woocommerce-checkout #payment ul.payment_methods > li {
  margin: 0;
  padding: 14px 16px;
  background: var(--cb-cream);
  border: 1px solid var(--cb-sand);
  border-radius: 10px;
  list-style: none;
  transition: border-color .15s ease, background .15s ease, box-shadow .15s ease;
}
body.cb-new-checkout form.checkout.woocommerce-checkout #payment ul.wc_payment_methods > li:hover,
body.cb-new-checkout form.checkout.woocommerce-checkout #payment ul.payment_methods > li:hover {
  border-color: var(--cb-ink);
  box-shadow: 0 4px 12px rgba(7, 56, 76, .05);
}

body.cb-new-checkout form.checkout.woocommerce-checkout #payment ul.wc_payment_methods > li:has(input:checked),
body.cb-new-checkout form.checkout.woocommerce-checkout #payment ul.payment_methods > li:has(input:checked) {
  border-color: var(--cb-ink);
  background: var(--cb-blush);
  box-shadow: inset 0 0 0 1px var(--cb-ink);
}

body.cb-new-checkout form.checkout.woocommerce-checkout #payment ul.wc_payment_methods > li label,
body.cb-new-checkout form.checkout.woocommerce-checkout #payment ul.payment_methods > li label {
  display: inline-flex;
  align-items: center;
  gap: 9px;
  margin: 0;
  font-size: 13px;
  font-weight: 700;
  color: var(--cb-ink);
  cursor: pointer;
}
body.cb-new-checkout form.checkout.woocommerce-checkout #payment ul.wc_payment_methods > li input.input-radio,
body.cb-new-checkout form.checkout.woocommerce-checkout #payment ul.payment_methods > li input.input-radio {
  margin: 0;
  accent-color: var(--cb-red);
}

body.cb-new-checkout form.checkout.woocommerce-checkout #payment div.payment_box {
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
body.cb-new-checkout form.checkout.woocommerce-checkout #payment div.payment_box::before { display: none; }
body.cb-new-checkout form.checkout.woocommerce-checkout #payment div.payment_box p { margin: 0; font-size: 12px; }
body.cb-new-checkout form.checkout.woocommerce-checkout #payment div.payment_box strong { color: var(--cb-ink); }

/* ---------- Place order ---------- */
body.cb-new-checkout form.checkout.woocommerce-checkout #payment .form-row.place-order { margin: 0; padding: 0; }
body.cb-new-checkout form.checkout.woocommerce-checkout #place_order {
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
body.cb-new-checkout form.checkout.woocommerce-checkout #place_order:hover {
  background: var(--cb-red-hover) !important;
  color: #fff !important;
  box-shadow: 0 10px 22px rgba(185, 28, 34, .24);
}
body.cb-new-checkout form.checkout.woocommerce-checkout #place_order:active { transform: translateY(1px); }
body.cb-new-checkout form.checkout.woocommerce-checkout #place_order:focus-visible {
  outline: 3px solid rgba(217, 37, 42, .35);
  outline-offset: 2px;
}

/* ---------- Shell, top bar & trust row (injected by JS) ---------- */
body.cb-new-checkout .cb-checkout-shell {
  width: 100%;
  max-width: 1160px;
  margin: 0 auto;
  padding: 28px 24px;
  background: #FFF7F0;
  border-radius: 18px;
}

body.cb-new-checkout .cb-checkout-topbar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  margin: 0 0 24px;
  font-family: 'Nunito Sans', system-ui, -apple-system, 'Segoe UI', sans-serif;
}
body.cb-new-checkout .cb-checkout-topbar .cb-back {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  font-size: 12.5px;
  font-weight: 700;
  color: #07384C;
  text-decoration: none;
}
body.cb-new-checkout .cb-checkout-topbar .cb-back:hover { text-decoration: underline; }
body.cb-new-checkout .cb-checkout-topbar .cb-back svg { width: 15px; height: 15px; }
body.cb-new-checkout .cb-checkout-topbar .cb-secure {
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
body.cb-new-checkout .cb-checkout-topbar .cb-secure svg { width: 14px; height: 14px; color: #07384C; }

body.cb-new-checkout form.checkout.woocommerce-checkout .cb-trust {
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
body.cb-new-checkout form.checkout.woocommerce-checkout .cb-trust span { display: inline-flex; align-items: center; gap: 5px; }
body.cb-new-checkout form.checkout.woocommerce-checkout .cb-trust svg { width: 14px; height: 14px; color: var(--cb-ink); }

/* ---------- Phone / M-Pesa dialog ---------- */
body.cb-new-checkout form.checkout.woocommerce-checkout dialog.cb-phone-dialog {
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
body.cb-new-checkout form.checkout.woocommerce-checkout dialog.cb-phone-dialog::backdrop { background: rgba(7, 56, 76, .55); }
body.cb-new-checkout form.checkout.woocommerce-checkout dialog.cb-phone-dialog::before {
  content: "";
  position: absolute;
  inset: 0 0 auto;
  height: 7px;
  background: linear-gradient(90deg, var(--cb-pink), var(--cb-red));
}

body.cb-new-checkout form.checkout.woocommerce-checkout dialog.cb-phone-dialog .cb-phone-cancel {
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

body.cb-new-checkout form.checkout.woocommerce-checkout dialog.cb-phone-dialog .cb-dialog-brand {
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
body.cb-new-checkout form.checkout.woocommerce-checkout dialog.cb-phone-dialog .cb-dialog-brand img {
  display: block;
  width: 180px;
  height: 52px;
  max-width: 80%;
  max-height: 52px;
  object-fit: contain;
}

body.cb-new-checkout form.checkout.woocommerce-checkout dialog.cb-phone-dialog #cb-phone-title {
  font-size: 20px;
  line-height: 1.3;
  text-align: center;
  margin: 16px 0;
  font-weight: 800;
}

body.cb-new-checkout form.checkout.woocommerce-checkout dialog.cb-phone-dialog .cb-dialog-total {
  padding: 14px 12px;
  margin: 0 0 18px;
  border: 1px solid var(--cb-sand);
  border-radius: 12px;
  text-align: center;
  background: var(--cb-blush);
}
body.cb-new-checkout form.checkout.woocommerce-checkout dialog.cb-phone-dialog .cb-dialog-total span {
  display: block;
  color: var(--cb-pink);
  font-size: 12px;
  line-height: 1.4;
  font-weight: 800;
  letter-spacing: .02em;
}
body.cb-new-checkout form.checkout.woocommerce-checkout dialog.cb-phone-dialog .cb-dialog-total strong {
  display: block;
  color: var(--cb-ink);
  font-size: 26px;
  line-height: 1.3;
  margin-top: 4px;
  font-family: var(--cb-mono);
}

body.cb-new-checkout form.checkout.woocommerce-checkout dialog.cb-phone-dialog #billing_phone_field {
  display: block;
  width: 100%;
  float: none;
  margin: 0;
  padding: 0;
}
body.cb-new-checkout form.checkout.woocommerce-checkout dialog.cb-phone-dialog #billing_phone_field label {
  display: block;
  text-align: center;
  font-size: 12px;
  font-weight: 700;
  line-height: 1.5;
  margin: 0 0 8px;
  color: var(--cb-muted);
}

body.cb-new-checkout form.checkout.woocommerce-checkout dialog.cb-phone-dialog .cb-phone-input-wrap {
  display: flex;
  align-items: center;
  overflow: hidden;
  border: 1px solid var(--cb-sand);
  border-radius: var(--cb-radius-sm);
  background: var(--cb-cream);
}
body.cb-new-checkout form.checkout.woocommerce-checkout dialog.cb-phone-dialog .cb-phone-prefix {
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
body.cb-new-checkout form.checkout.woocommerce-checkout dialog.cb-phone-dialog input#billing_phone {
  min-width: 0;
  width: 100%;
  border: 0 !important;
  background: transparent !important;
  box-shadow: none !important;
  font-size: 16px;
  padding: 12px 10px;
  border-radius: 0;
}
body.cb-new-checkout form.checkout.woocommerce-checkout dialog.cb-phone-dialog .cb-phone-guidance {
  font-size: 11px;
  line-height: 1.5;
  color: var(--cb-muted);
  margin: 10px 0;
}
body.cb-new-checkout form.checkout.woocommerce-checkout dialog.cb-phone-dialog .cb-phone-error {
  color: var(--cb-red-hover);
  font-size: 12px;
  margin: 8px 0 0;
}
body.cb-new-checkout form.checkout.woocommerce-checkout dialog.cb-phone-dialog .cb-phone-actions { display: block; margin-top: 14px; }
body.cb-new-checkout form.checkout.woocommerce-checkout dialog.cb-phone-dialog button.cb-phone-proceed {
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
body.cb-new-checkout form.checkout.woocommerce-checkout dialog.cb-phone-dialog button.cb-phone-proceed:hover { background: var(--cb-red-hover) !important; }
body.cb-new-checkout form.checkout.woocommerce-checkout dialog.cb-phone-dialog button.cb-phone-proceed:disabled { opacity: .6; cursor: wait; }

/* ---------- Responsive ---------- */
@media (max-width: 991px) {
  body.cb-new-checkout form.checkout.woocommerce-checkout { grid-template-columns: 1fr; row-gap: 22px; }
  body.cb-new-checkout form.checkout.woocommerce-checkout #customer_details,
  body.cb-new-checkout form.checkout.woocommerce-checkout #order_review { grid-column: 1; grid-row: auto; }
  body.cb-new-checkout form.checkout.woocommerce-checkout #order_review { position: static; top: auto; }
}

@media (max-width: 600px) {
  body.cb-new-checkout .cb-checkout-shell { padding: 20px 14px; border-radius: 14px; }
  body.cb-new-checkout .cb-checkout-topbar { margin-bottom: 18px; }

  body.cb-new-checkout form.checkout.woocommerce-checkout .woocommerce-billing-fields,
  body.cb-new-checkout form.checkout.woocommerce-checkout .woocommerce-shipping-fields,
  body.cb-new-checkout form.checkout.woocommerce-checkout .woocommerce-additional-fields,
  body.cb-new-checkout form.checkout.woocommerce-checkout .cb-checkout-card,
  body.cb-new-checkout form.checkout.woocommerce-checkout #order_review { padding: 20px; }

  body.cb-new-checkout form.checkout.woocommerce-checkout .woocommerce-billing-fields__field-wrapper,
  body.cb-new-checkout form.checkout.woocommerce-checkout .woocommerce-shipping-fields__field-wrapper {
    grid-template-columns: 1fr;
    gap: 15px;
  }

  body.cb-new-checkout form.checkout.woocommerce-checkout #shipping_method li,
  body.cb-new-checkout form.checkout.woocommerce-checkout .woocommerce-shipping-methods li,
  body.cb-new-checkout form.checkout.woocommerce-checkout #payment ul.wc_payment_methods > li,
  body.cb-new-checkout form.checkout.woocommerce-checkout #payment ul.payment_methods > li { padding: 13px 14px; }

  body.cb-new-checkout form.checkout.woocommerce-checkout #place_order { font-size: 14px; padding: 15px 16px; }
  body.cb-new-checkout form.checkout.woocommerce-checkout dialog.cb-phone-dialog { padding: 28px 18px 18px; }
}
CB_CHECKOUT_CSS;

    wp_add_inline_style( 'cb-checkout-cards', $css );

    wp_register_script( 'cb-checkout-phone-dialog', false, array( 'jquery' ), '2.3.0', true );
    wp_enqueue_script( 'cb-checkout-phone-dialog' );

    $script = <<<'CB_CHECKOUT_DIALOG_JS'
jQuery(function ($) {
 'use strict';
 var form = document.querySelector('form.checkout.woocommerce-checkout');
 if (!form || form.dataset.cbDialogReady === 'true') return;
 form.dataset.cbDialogReady = 'true';
 form.classList.add('cb-checkout-enhanced');
 var phoneField = form.querySelector('#billing_phone_field'), phone = form.querySelector('#billing_phone');
 var canDialog = (typeof HTMLDialogElement !== 'undefined' && HTMLDialogElement.prototype.showModal);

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

 // ---- Layout: contact card, live delivery card, order summary ----
 function selectedShipping() {
   var methods = document.querySelector('#cb-delivery-card #shipping_method, #cb-delivery-card .woocommerce-shipping-methods');
   if (!methods) return null;
   var checked = methods.querySelector('input[type="radio"]:checked');
   if (!checked) return null;
   var li = checked.closest('li');
   var label = li ? li.querySelector('label') : null;
   if (!li || !label) return null;
   var clone = label.cloneNode(true);
   Array.prototype.forEach.call(clone.querySelectorAll('.amount, .woocommerce-Price-amount, .cb-delivery-option__detail, small'), function (n) { n.remove(); });
   var name = (clone.textContent || '').replace(/\s+/g, ' ').trim();
   var feeEl = li.querySelector('.amount, .woocommerce-Price-amount, .cb-delivery-option__fee');
   var fee = feeEl ? feeEl.textContent.replace(/\s+/g, ' ').trim() : '';
   return { name: name, fee: fee };
 }

 function refreshShippingSummary() {
   var cell = form.querySelector('.woocommerce-shipping-totals td');
   if (!cell) return;
   var info = selectedShipping();
   if (!info) return;
   cell.textContent = '';
   var n = document.createElement('span');
   n.textContent = info.name;
   cell.appendChild(n);
   if (info.fee) {
     var f = document.createElement('span');
     f.className = 'cb-ship-fee';
     f.textContent = info.fee;
     cell.appendChild(f);
   }
 }

 function buildDeliveryCard() {
   var details = form.querySelector('#customer_details');
   if (!details) return;
   var billing = details.querySelector('.woocommerce-billing-fields');
   var review = form.querySelector('#order_review');
   var methods = (review && review.querySelector('#shipping_method, .woocommerce-shipping-methods')) ||
                 form.querySelector('#shipping_method, .woocommerce-shipping-methods');
   var address = form.querySelector('#billing_address_1_field');
   var city = form.querySelector('#billing_city_field');
   var card = document.getElementById('cb-delivery-card');

   if (!methods && !address && !city) {
     if (card && card.parentNode) card.parentNode.removeChild(card);
     return;
   }

   if (!card) {
     card = document.createElement('div');
     card.id = 'cb-delivery-card';
     card.className = 'cb-checkout-card cb-delivery-card';
     var h = document.createElement('h3');
     h.textContent = '2. Delivery or Shop Pickup';
     card.appendChild(h);
     if (billing && billing.parentNode) {
       billing.parentNode.insertBefore(card, billing.nextSibling);
     } else {
       details.appendChild(card);
     }
   }

   // Town belongs with delivery, not in the contact card.
   if (city && city.parentNode !== card) {
     card.insertBefore(city, card.children[1] || null);
   }

   if (methods) {
     // Drop stale copies left by a prior AJAX refresh, then move the live radios in.
     var stale = card.querySelectorAll('#shipping_method, .woocommerce-shipping-methods');
     for (var i = 0; i < stale.length; i++) {
       if (stale[i] !== methods && stale[i].parentNode) stale[i].parentNode.removeChild(stale[i]);
     }
     if (methods.parentNode !== card) {
       // Keep town above and address below the live option list.
       if (address && address.parentNode === card) card.insertBefore(methods, address);
       else card.appendChild(methods);
       methods.addEventListener('change', refreshShippingSummary);
     }
     refreshShippingSummary();
   }

   if (address && address.parentNode !== card) card.appendChild(address);

   var cardTitle = card.querySelector('h3');
   if (cardTitle) cardTitle.textContent = methods ? '2. Delivery or Shop Pickup' : '2. Delivery Address';
 }

 function layout() {
   var billing = form.querySelector('.woocommerce-billing-fields');
   if (billing) {
     billing.classList.add('cb-checkout-card');
     var title = billing.querySelector('h3');
     if (title) title.textContent = '1. Your Contact Details';
   }

   buildDeliveryCard();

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

 layout();
 $(document.body).on('updated_checkout.cbLayout', function () { layout(); });

 // Without a phone field or <dialog> support we still keep the improved layout.
 if (!canDialog || !phoneField || !phone) return;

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
