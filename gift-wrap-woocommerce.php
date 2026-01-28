<?php
/**
 * Dárkové balení pro WooCommerce
 * Cena: 150 Kč včetně DPH
 *
 * Tento skript počítá s daňovou třídou WooCommerce a automaticky
 * vypočítá cenu bez DPH tak, aby konečná cena byla 150 Kč včetně DPH.
 */

// --- DÁRKOVÉ BALENÍ (150 Kč včetně DPH) ---

// Nastavení konečné ceny včetně DPH
define('GIFT_WRAP_PRICE_INCL_TAX', 150);

/**
 * Vypočítá cenu bez DPH na základě nastavené daňové třídy
 *
 * @return float Cena bez DPH
 */
function get_gift_wrap_price_excl_tax() {
    $price_incl_tax = GIFT_WRAP_PRICE_INCL_TAX;

    // Získání daňových sazeb pro standardní daňovou třídu
    $tax_rates = WC_Tax::get_rates('');

    if (!empty($tax_rates)) {
        // Výpočet celkové daňové sazby (může být více sazeb)
        $tax_rate = 0;
        foreach ($tax_rates as $rate) {
            $tax_rate += $rate['rate'];
        }

        // Výpočet ceny bez DPH: cena_s_dph / (1 + sazba/100)
        $price_excl_tax = $price_incl_tax / (1 + ($tax_rate / 100));
    } else {
        // Pokud nejsou definovány daně, použijeme plnou cenu
        $price_excl_tax = $price_incl_tax;
    }

    return round($price_excl_tax, 2);
}

/**
 * Zobrazení checkboxu v košíku a pokladně
 */
add_action('woocommerce_review_order_before_order_total', 'gift_wrap_checkout_field');
add_action('woocommerce_cart_totals_before_order_total', 'gift_wrap_checkout_field');
function gift_wrap_checkout_field() {
    // Zobrazujeme zákazníkovi vždy cenu včetně DPH
    $display_price = GIFT_WRAP_PRICE_INCL_TAX;
    $checked = WC()->session->get('gift_wrap_active') ? 'checked="checked"' : '';

    echo '<tr class="gift-wrap-option">
            <td colspan="2">
                <div style="background: #fff9e6; padding: 15px; border: 2px solid #fbaf5d; border-radius: 8px; margin: 10px 0;">
                    <label style="display: flex; align-items: center; cursor: pointer; margin-bottom: 0; font-weight: bold;">
                        <input type="checkbox" name="gift_wrap_checkbox" id="gift_wrap_checkbox" value="1" ' . $checked . ' style="margin-right: 12px; transform: scale(1.3);">
                        <span>🎁 Chci dárkové balení (+ ' . $display_price . ' Kč)</span>
                    </label>
                    <small style="display: block; margin-top: 5px; color: #666; font-weight: normal; margin-left: 28px;">Zabalíme vaše zboží luxusně a s láskou.</small>
                </div>
            </td>
          </tr>';
}

/**
 * AJAX update při změně checkboxu
 */
add_action('wp_footer', 'gift_wrap_scripts');
function gift_wrap_scripts() {
    if (!is_cart() && !is_checkout()) {
        return;
    }
    ?>
    <script>
        (function($){
            $(document.body).on('change', 'input[name="gift_wrap_checkbox"]', function(){
                var is_checked = $(this).is(':checked') ? '1' : '0';
                $.ajax({
                    type: 'POST',
                    url: wc_checkout_params.ajax_url,
                    data: {
                        action: 'set_gift_wrap_session',
                        gift_wrap: is_checked
                    },
                    success: function() {
                        $(document.body).trigger('update_checkout');
                        $(document.body).trigger('wc_update_cart');
                    }
                });
            });
        })(jQuery);
    </script>
    <?php
}

/**
 * Uložení stavu do session
 */
add_action('wp_ajax_set_gift_wrap_session', 'set_gift_wrap_session');
add_action('wp_ajax_nopriv_set_gift_wrap_session', 'set_gift_wrap_session');
function set_gift_wrap_session() {
    if (isset($_POST['gift_wrap'])) {
        WC()->session->set('gift_wrap_active', sanitize_text_field($_POST['gift_wrap']) === '1');
    }
    wp_die();
}

/**
 * Výpočet a přidání poplatku do košíku
 *
 * Přidáváme cenu BEZ DPH a WooCommerce automaticky dopočítá DPH
 * podle nastavené daňové třídy, takže výsledná cena bude 150 Kč včetně DPH
 */
add_action('woocommerce_cart_calculate_fees', 'add_gift_wrap_fee', 20);
function add_gift_wrap_fee($cart) {
    if (is_admin() && !defined('DOING_AJAX')) {
        return;
    }

    if (WC()->session->get('gift_wrap_active')) {
        // Získáme cenu bez DPH - WooCommerce pak přidá DPH podle nastavení
        $price_excl_tax = get_gift_wrap_price_excl_tax();

        // Třetí parametr true = poplatek je zdanitelný (přidá se DPH)
        // Čtvrtý parametr = daňová třída (prázdný string = standardní třída)
        $cart->add_fee('Dárkové balení', $price_excl_tax, true, '');
    }
}

/**
 * Uložení informace do objednávky
 */
add_action('woocommerce_checkout_create_order', 'save_gift_wrap_order_meta', 10, 2);
function save_gift_wrap_order_meta($order, $data) {
    if (WC()->session->get('gift_wrap_active')) {
        $order->update_meta_data('_gift_wrap_active', 'Ano');
        $order->update_meta_data('_gift_wrap_price', GIFT_WRAP_PRICE_INCL_TAX);
    }
}

/**
 * Vyčištění session po dokončení objednávky
 */
add_action('woocommerce_thankyou', 'clear_gift_wrap_session');
function clear_gift_wrap_session() {
    WC()->session->set('gift_wrap_active', false);
}

/**
 * Zobrazení v detailu objednávky v administraci
 */
add_action('woocommerce_admin_order_data_after_billing_address', 'display_gift_wrap_in_admin', 10, 1);
function display_gift_wrap_in_admin($order) {
    $gift_wrap = $order->get_meta('_gift_wrap_active');
    if ($gift_wrap === 'Ano') {
        $price = $order->get_meta('_gift_wrap_price');
        echo '<p><strong>🎁 Dárkové balení:</strong> <span style="color:green;">ANO</span>';
        if ($price) {
            echo ' (' . $price . ' Kč vč. DPH)';
        }
        echo '</p>';
    }
}
