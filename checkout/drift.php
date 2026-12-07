/**
 * Cute Baby Shop — simplified classic checkout + branded checkout UI.
 *
 * Keeps the checkout to name, delivery town, delivery/pickup option,
 * location detail, and M-Pesa phone number while preserving billing country
 * internally for WooCommerce tax/shipping compatibility.
 *
 * The presentation layer (CSS + phone dialog) is injected only on the classic
 * checkout page at /new-checkout/. Gateway and server validation are unchanged;
 * no-JS visitors simply get the native checkout form.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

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
 * 1. Simplify & extend the checkout fields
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
        'placeholder' => 'e.g. Kilimani Ring Rd, Agro House, or Nakuru Town',
        'required'    => true,
        'class'       => array( 'form-row-wide' ),
        'priority'    => 35,
    );

    $fields['billing']['billing_phone']['label']       = 'M-Pesa phone number';
    $fields['billing']['billing_phone']['placeholder'] = 'M-Pesa phone number';
    $fields['billing']['billing_phone']['required']    = true;
    $fields['billing']['billing_phone']['priority']    = 40;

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
 * 2. Save & validate selected delivery/pickup option
 * ---------------------------------------------------------------------- */
add_action( 'woocommerce_checkout_process', function () {
    if ( ! cb_is_new_checkout_page() ) {
        return;
    }

    if ( empty( $_POST['cb_delivery_method'] ) ) {
        wc_add_notice( 'Please select a delivery or shop pickup option.', 'error' );
    }
} );

add_action( 'woocommerce_checkout_update_order_meta', function ( $order_id ) {
    if ( ! cb_is_new_checkout_page() ) {
        return;
    }

    if ( ! empty( $_POST['cb_delivery_method'] ) ) {
        $chosen = sanitize_text_field( wp_unslash( $_POST['cb_delivery_method'] ) );
        update_post_meta( $order_id, '_cb_delivery_method', $chosen );
    }
} );

/* -------------------------------------------------------------------------
 * 3. Branded checkout presentation (classic checkout on /new-checkout/ only)
 * ---------------------------------------------------------------------- */
add_action( 'wp_enqueue_scripts', function () {
    if ( ! cb_is_new_checkout_page() ) {
        return;
    }

    wp_register_style( 'cb-checkout-cards', false, array(), '2.3.0' );
    wp_enqueue_style( 'cb-checkout-cards' );

    $css = <<<'CB_CHECKOUT_CSS'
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

form.cb-checkout-enhanced::before,
form.cb-checkout-enhanced::after { content: none !important; display: none !important; }

form.cb-checkout-enhanced > .woocommerce-NoticeGroup,
form.cb-checkout-enhanced > .woocommerce-error,
form.cb-checkout-enhanced > .woocommerce-info,
form.cb-checkout-enhanced > .woocommerce-message { grid-column: 1 / -1; }

form.cb-checkout-enhanced > dialog.cb-phone-dialog { grid-column: 1 / -1; }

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

.cb-delivery-options {
  display: grid;
  gap: 10px;
  margin: 0 0 18px;
}

.cb-delivery-option {
  display: flex;
  align-items: flex-start;
  gap: 12px;
  padding: 14px 16px;
  background: var(--cb-cream);
  border: 1px solid var(--cb-sand);
  border-radius: 10px;
  cursor: pointer;
  transition: border-color .15s ease, background .15s ease, box-shadow .15s ease;
}

.cb-delivery-option:hover {
  border-color: var(--cb-ink);
  box-shadow: 0 4px 12px rgba(7, 56, 76, .05);
}

.cb-delivery-option:has(input:checked) {
  border-color: var(--cb-ink);
  background: rgba(255, 240, 243, .7);
  box-shadow: inset 0 0 0 1px var(--cb-ink);
}

.cb-delivery-option input[type="radio"] {
  flex: none;
  margin: 3px 0 0;
  accent-color: var(--cb-red);
}

.cb-delivery-option__body {
  flex: 1;
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  justify-content: space-between;
  gap: 4px 12px;
}

.cb-delivery-option__title {
  font-size: 13px;
  font-weight: 700;
  color: var(--cb-ink);
}

.cb-delivery-option__fee {
  font-family: var(--cb-mono);
  font-size: 12px;
  font-weight: 700;
  color: var(--cb-ink);
  white-space: nowrap;
}

.cb-delivery-option__detail {
  flex-basis: 100%;
  font-size: 11.5px;
  line-height: 1.45;
  color: var(--cb-muted);
}

.cb-delivery-location-slot {
  margin-top: 4px;
}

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

form.cb-checkout-enhanced .form-row .input-text:focus,
form.cb-checkout-enhanced .form-row select:focus,
form.cb-checkout-enhanced .form-row textarea:focus {
  background: #fff;
  border-color: var(--cb-ink);
  box-shadow: 0 0 0 3px rgba(7, 56, 76, .09);
}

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
  overflow: hidden;
}
form.cb-checkout-enhanced dialog.cb-phone-dialog .cb-dialog-brand img {
  display: block;
  width: 180px;
  height: 52px;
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
  font-weight: 800;
}
form.cb-checkout-enhanced dialog.cb-phone-dialog .cb-dialog-total strong {
  display: block;
  color: var(--cb-ink);
  font-size: 26px;
  margin-top: 4px;
  font-family: var(--cb-mono);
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
}
form.cb-checkout-enhanced dialog.cb-phone-dialog input#billing_phone {
  min-width: 0;
  width: 100%;
  border: 0 !important;
  background: transparent !important;
  box-shadow: none !important;
  font-size: 16px;
  padding: 12px 10px;
}
form.cb-checkout-enhanced dialog.cb-phone-dialog .cb-phone-guidance {
  font-size: 11px;
  color: var(--cb-muted);
  margin: 10px 0;
}
form.cb-checkout-enhanced dialog.cb-phone-dialog .cb-phone-error {
  color: var(--cb-red-hover);
  font-size: 12px;
  margin: 8px 0 0;
}
form.cb-checkout-enhanced dialog.cb-phone-dialog .cb-phone-actions { margin-top: 14px; }
form.cb-checkout-enhanced dialog.cb-phone-dialog button.cb-phone-proceed {
  width: 100%;
  background: var(--cb-red) !important;
  border: 0;
  border-radius: var(--cb-radius-sm) !important;
  color: #fff !important;
  font-size: 15px;
  font-weight: 700;
  padding: 14px 12px;
  cursor: pointer;
}

@media (max-width: 991px) {
  form.cb-checkout-enhanced { grid-template-columns: 1fr; row-gap: 22px; }
  form.cb-checkout-enhanced #customer_details,
  form.cb-checkout-enhanced #order_review { grid-column: 1; grid-row: auto; }
  form.cb-checkout-enhanced #order_review { position: static; top: auto; }
}

@media (max-width: 600px) {
  .woocommerce.cb-checkout-shell { padding: 20px 14px; border-radius: 14px; }
  form.cb-checkout-enhanced .woocommerce-billing-fields,
  form.cb-checkout-enhanced .cb-checkout-card,
  form.cb-checkout-enhanced #order_review { padding: 20px; }
  form.cb-checkout-enhanced .woocommerce-billing-fields__field-wrapper {
    grid-template-columns: 1fr;
    gap: 15px;
  }
}
CB_CHECKOUT_CSS;

    wp_add_inline_style( 'cb-checkout-cards', $css );

    wp_register_script( 'cb-checkout-phone-dialog', false, array( 'jquery', 'wc-checkout' ), '2.3.0', true );
    wp_enqueue_script( 'cb-checkout-phone-dialog' );

    $script = <<<'CB_CHECKOUT_DIALOG_JS'
jQuery(function ($) {
  'use strict';
  var form = document.querySelector('form.checkout.woocommerce-checkout');
  if (!form || typeof HTMLDialogElement === 'undefined' || !HTMLDialogElement.prototype.showModal ||
      form.dataset.cbDialogReady === 'true') return;
  var phoneField = form.querySelector('#billing_phone_field'), phone = form.querySelector('#billing_phone');
  if (!phoneField || !phone) return;

  var wooWrap = form.closest('.woocommerce') || form.parentNode;
  if (wooWrap) {
    wooWrap.classList.add('cb-checkout-shell');
    if (!wooWrap.querySelector('.cb-checkout-topbar')) {
      var topbar = document.createElement('div');
      topbar.className = 'cb-checkout-topbar';
      topbar.innerHTML = '<a class="cb-back" href="/shop/">Back to Shop</a><div class="cb-secure">1-Step Kenyan Express Checkout · No Account Required</div>';
      wooWrap.insertBefore(topbar, form);
    }
  }

  var deliveryOptions = [
    {
      id: 'cb_del_cbd',
      value: 'nairobi_cbd_same_day',
      title: 'Nairobi CBD Same-Day',
      detail: 'Free delivery for orders before 12pm',
      fee: 'Free',
      checked: true
    },
    {
      id: 'cb_del_estates',
      value: 'nairobi_estates_rider',
      title: 'Nairobi Estates Rider',
      detail: 'Same-day doorstep delivery (Westlands, Kilimani, South B/C, Kasarani) · Pay on Delivery eligible',
      fee: 'KSH 250.00',
      checked: false
    },
    {
      id: 'cb_del_agro',
      value: 'pickup_town_agro_house',
      title: 'Pickup: Town (Agro House)',
      detail: 'Moi Avenue, Agro House, 3rd Floor Room 9 · Ready in 2 hrs',
      fee: 'Free',
      checked: false
    },
    {
      id: 'cb_del_rongai',
      value: 'pickup_ongata_rongai',
      title: 'Pickup: Ongata Rongai Shop',
      detail: 'Next to Equity Bank · Mon–Sat 8am–8:30pm, Sun 9am–7pm',
      fee: 'Free',
      checked: false
    },
    {
      id: 'cb_del_upcountry',
      value: 'upcountry_courier',
      title: 'Upcountry Courier (G4S / Wells Fargo)',
      detail: '1–2 business days across Kenya (Mombasa, Kisumu, Nakuru, Eldoret)',
      fee: 'KSH 450.00',
      checked: false
    }
  ];

  function buildDeliveryCard() {
    var customerDetails = form.querySelector('#customer_details');
    if (!customerDetails || form.querySelector('.cb-delivery-card')) return;

    var card = document.createElement('section');
    card.className = 'cb-checkout-card cb-delivery-card';
    card.innerHTML = '<h3>2. Delivery or Shop Pickup</h3><div class="cb-delivery-options"></div><div class="cb-delivery-location-slot"></div>';

    var list = card.querySelector('.cb-delivery-options');
    deliveryOptions.forEach(function (opt) {
      var label = document.createElement('label');
      label.className = 'cb-delivery-option';
      label.setAttribute('for', opt.id);

      var radio = document.createElement('input');
      radio.type = 'radio';
      radio.name = 'cb_delivery_method';
      radio.id = opt.id;
      radio.value = opt.value;
      radio.checked = Boolean(opt.checked);

      var body = document.createElement('span');
      body.className = 'cb-delivery-option__body';

      var title = document.createElement('span');
      title.className = 'cb-delivery-option__title';
      title.textContent = opt.title;

      var fee = document.createElement('span');
      fee.className = 'cb-delivery-option__fee';
      fee.textContent = opt.fee;

      var detail = document.createElement('span');
      detail.className = 'cb-delivery-option__detail';
      detail.textContent = opt.detail;

      body.appendChild(title);
      body.appendChild(fee);
      body.appendChild(detail);

      label.appendChild(radio);
      label.appendChild(body);
      list.appendChild(label);
    });

    var addressField = form.querySelector('#billing_address_1_field');
    if (addressField) {
      card.querySelector('.cb-delivery-location-slot').appendChild(addressField);
    }

    customerDetails.appendChild(card);
  }

  var dialog = document.createElement('dialog');
  dialog.className = 'cb-phone-dialog';
  dialog.setAttribute('aria-labelledby', 'cb-phone-title');
  dialog.innerHTML = "<button type=\"button\" class=\"cb-phone-cancel\" aria-label=\"Close\">×</button><div class=\"cb-dialog-brand\">Cute Baby</div><h2 id=\"cb-phone-title\">Helloo......</h2><div class=\"cb-dialog-total\"><span>YOUR BABY'S BILL IS 💝</span><strong class=\"cb-dialog-total-value\"></strong></div><div class=\"cb-phone-slot\"></div><p class=\"cb-phone-guidance\">Approve the M-Pesa prompt once on your phone, then wait for confirmation.</p><p class=\"cb-phone-error\" role=\"alert\"></p><div class=\"cb-phone-actions\"><button type=\"button\" class=\"button alt cb-phone-proceed\">Send M-Pesa Prompt</button></div>";
  form.appendChild(dialog);
  dialog.querySelector('.cb-phone-slot').appendChild(phoneField);

  var phoneLabel = phoneField.querySelector('label');
  if (phoneLabel) phoneLabel.textContent = "Mama / Papa's Safaricom Number *";

  var inputWrap = document.createElement('div');
  inputWrap.className = 'cb-phone-input-wrap';
  phone.parentNode.insertBefore(inputWrap, phone);
  inputWrap.appendChild(phone);

  var visualPrefix = document.createElement('span');
  visualPrefix.className = 'cb-phone-prefix';
  visualPrefix.textContent = '+254';
  visualPrefix.setAttribute('aria-hidden', 'true');
  inputWrap.insertBefore(visualPrefix, phone);
  phone.placeholder = '07XXXXXXXX';

  var brandImage = document.createElement('img');
  brandImage.src = 'https://cutebabyshop.co.ke/wp-content/uploads/2026/10/WhatsApp-Image-2026-10-17-at-10.20.06-AM-1-1.jpeg';
  brandImage.alt = 'Cute Baby';
  dialog.querySelector('.cb-dialog-brand').replaceChildren(brandImage);

  function refreshDialogTotal() {
    var amount = form.querySelector('.order-total .woocommerce-Price-amount, .order-total .amount');
    dialog.querySelector('.cb-dialog-total-value').textContent = amount ? amount.textContent.trim() : 'See order total below';
  }

  var cancel = dialog.querySelector('.cb-phone-cancel');
  var proceed = dialog.querySelector('.cb-phone-proceed');
  var error = dialog.querySelector('.cb-phone-error');
  var placeOrderBtn = form.querySelector('#place_order');
  var allowNativeSubmit = false;
  var returnFocus = null;

  function openPhoneDialog(triggerEl) {
    if (!dialog) return;
    returnFocus = triggerEl || document.activeElement;
    error.textContent = '';
    refreshDialogTotal();
    if (typeof dialog.showModal === 'function' && !dialog.open) {
      dialog.showModal();
      setTimeout(function () {
        if (phone) phone.focus();
      }, 30);
    }
  }

  $(form).on('click', '#place_order', function (e) {
    if (allowNativeSubmit) {
      allowNativeSubmit = false;
      return true;
    }
    e.preventDefault();
    e.stopImmediatePropagation();
    openPhoneDialog(this);
    return false;
  });

  $(form).on('checkout_place_order', function () {
    if (allowNativeSubmit) {
      allowNativeSubmit = false;
      return true;
    }
    openPhoneDialog(placeOrderBtn);
    return false;
  });

  cancel.addEventListener('click', function () {
    dialog.close();
    if (returnFocus && typeof returnFocus.focus === 'function') returnFocus.focus();
  });

  proceed.addEventListener('click', function () {
    error.textContent = '';
    var raw = (phone.value || '').replace(/\D+/g, '');
    var validLocal = /^(07|01)\d{8}$/.test(raw);
    var validIntl  = /^254(7|1)\d{8}$/.test(raw);

    if (!validLocal && !validIntl) {
      error.textContent = 'Enter a valid Kenyan mobile number (e.g. 0712345678).';
      phone.focus();
      return;
    }

    allowNativeSubmit = true;
    dialog.close();

    if (placeOrderBtn) {
      placeOrderBtn.click();
    } else {
      $(form).trigger('submit');
    }
  });

  form.dataset.cbDialogReady = 'true';
  form.classList.add('cb-checkout-enhanced');

  var billing = form.querySelector('.woocommerce-billing-fields');
  if (billing) {
    billing.classList.add('cb-checkout-card');
    var title = billing.querySelector('h3');
    if (title) title.textContent = '1. Your Contact Details';
  }

  buildDeliveryCard();
  refreshDialogTotal();
  $(document.body).on('updated_checkout', function () {
    buildDeliveryCard();
    refreshDialogTotal();
  });
});
CB_CHECKOUT_DIALOG_JS;

    wp_add_inline_script( 'cb-checkout-phone-dialog', $script );
} );