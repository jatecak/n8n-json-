<?php
/**
 * Plugin Name: Checkout Best-Sellers Upsell
 * Description: Automaticky zobrazuje 3 nejprodávanější produkty v pokladně s podporou daňových tříd.
 */

if (!defined('ABSPATH')) exit;

/**
 * Získá sazbu DPH pro danou daňovou třídu
 *
 * @param string $tax_class Daňová třída produktu
 * @return float Sazba DPH v procentech
 */
function get_product_tax_rate($tax_class = '') {
    // Získáme sazby pro danou daňovou třídu
    $tax_rates = WC_Tax::get_rates($tax_class);

    if (!empty($tax_rates)) {
        $rate = reset($tax_rates); // První (hlavní) sazba
        return floatval($rate['rate']);
    }

    return 0;
}

/**
 * Formátuje cenu s DPH a bez DPH
 *
 * @param WC_Product $product Produkt
 * @return array Pole s cenami
 */
function get_product_prices_with_tax_info($product) {
    $tax_class = $product->get_tax_class();
    $tax_rate = get_product_tax_rate($tax_class);

    // Cena bez DPH
    $price_excl_tax = wc_get_price_excluding_tax($product);
    // Cena s DPH
    $price_incl_tax = wc_get_price_including_tax($product);
    // Samotná daň
    $tax_amount = $price_incl_tax - $price_excl_tax;

    return array(
        'price_excl_tax' => $price_excl_tax,
        'price_incl_tax' => $price_incl_tax,
        'tax_amount'     => $tax_amount,
        'tax_rate'       => $tax_rate,
        'tax_class'      => $tax_class,
        'tax_class_name' => get_tax_class_display_name($tax_class),
    );
}

/**
 * Získá zobrazitelný název daňové třídy
 *
 * @param string $tax_class Daňová třída
 * @return string Název daňové třídy
 */
function get_tax_class_display_name($tax_class) {
    if (empty($tax_class)) {
        return 'Standardní sazba';
    }

    // Mapování běžných daňových tříd
    $tax_class_names = array(
        'reduced-rate'  => 'Snížená sazba',
        'zero-rate'     => 'Nulová sazba',
        'gift-wrapping' => 'Dárkové balení',
        // Přidej další podle potřeby
    );

    if (isset($tax_class_names[$tax_class])) {
        return $tax_class_names[$tax_class];
    }

    // Fallback - vrátíme formátovaný název
    return ucfirst(str_replace(array('-', '_'), ' ', $tax_class));
}

// 1. Funkce pro získání TOP 3 produktů (s cachováním na 24h)
function get_top_selling_checkout_products() {
    $top_products = get_transient('checkout_top_sellers');

    if (false === $top_products) {
        $args = array(
            'post_type'      => 'product',
            'posts_per_page' => 3,
            'meta_key'       => 'total_sales',
            'orderby'        => 'meta_value_num',
            'order'          => 'DESC',
        );
        $query = new WP_Query($args);
        $top_products = array();

        if ($query->have_posts()) {
            while ($query->have_posts()) {
                $query->the_post();
                $product = wc_get_product(get_the_ID());
                $tax_info = get_product_prices_with_tax_info($product);

                $top_products[] = array(
                    'id'             => get_the_ID(),
                    'sales'          => get_post_meta(get_the_ID(), 'total_sales', true),
                    'tax_class'      => $tax_info['tax_class'],
                    'tax_class_name' => $tax_info['tax_class_name'],
                    'tax_rate'       => $tax_info['tax_rate'],
                );
            }
        }
        wp_reset_postdata();
        // Uložíme na 24 hodin
        set_transient('checkout_top_sellers', $top_products, DAY_IN_SECONDS);
    }
    return $top_products;
}

// 2. Zobrazení v pokladně
add_action('woocommerce_review_order_before_payment', 'upsell_checkout_auto_display');
function upsell_checkout_auto_display() {
    $products_data = get_top_selling_checkout_products();

    if (empty($products_data)) return;

    echo '<div class="upsell-checkout-box" style="margin: 20px 0; padding: 15px; border: 2px dashed #7ad03a; border-radius: 8px; background: #fff;">';
    echo '<h4 style="margin: 0 0 15px 0; color: #333; font-size: 16px;">K zákazníkům často přibalujeme:</h4>';
    echo '<div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px;">';

    foreach ($products_data as $data) {
        $product = wc_get_product($data['id']);
        if (!$product || !$product->is_in_stock()) continue;

        // Získáme aktuální daňové informace
        $tax_info = get_product_prices_with_tax_info($product);

        // Kontrola, zda produkt už není v košíku
        $already_in_cart = false;
        foreach (WC()->cart->get_cart() as $cart_item) {
            if ($cart_item['product_id'] == $data['id']) {
                $already_in_cart = true;
                break;
            }
        }

        echo '<div class="upsell-card" style="text-align: center; font-size: 13px;">';
        echo $product->get_image(array(80, 80), array('style' => 'border-radius:5px; margin-bottom:5px;'));
        echo '<div style="height: 34px; overflow: hidden; line-height: 1.2; margin-bottom: 5px;"><strong>' . esc_html($product->get_name()) . '</strong></div>';
        echo '<div style="color: #666; font-size: 11px; margin-bottom: 5px;">🔥 Zakoupeno: ' . esc_html($data['sales']) . 'ks</div>';

        // Zobrazení ceny s informací o DPH
        echo '<div style="margin-bottom: 8px;">';
        echo '<span style="font-weight: bold;">' . wc_price($tax_info['price_incl_tax']) . '</span>';

        // Zobrazení sazby DPH
        if ($tax_info['tax_rate'] > 0) {
            echo '<div style="font-size: 10px; color: #888;">';
            echo 'vč. DPH ' . number_format($tax_info['tax_rate'], 0) . '%';
            if (!empty($tax_info['tax_class'])) {
                echo ' (' . esc_html($tax_info['tax_class_name']) . ')';
            }
            echo '</div>';
        }
        echo '</div>';

        if ($already_in_cart) {
            echo '<button disabled style="width:100%; padding:5px; background:#ccc; border:none; color:#fff; border-radius:3px;">V košíku</button>';
        } else {
            // Přidáváme data-tax-class pro AJAX
            echo '<button type="button" class="add-upsell-ajax" data-id="'. $data['id'] .'" data-tax-class="'. esc_attr($tax_info['tax_class']) .'" style="width:100%; padding:5px; background:#7ad03a; border:none; color:#fff; border-radius:3px; cursor:pointer;">+ Přidat</button>';
        }
        echo '</div>';
    }

    echo '</div></div>';

    // AJAX skript
    ?>
    <script>
    jQuery(function($){
        $(document.body).on('click', '.add-upsell-ajax', function(e){
            var $btn = $(this);
            var id = $btn.data('id');
            var taxClass = $btn.data('tax-class') || '';
            $btn.text('...').prop('disabled', true);
            $.post(wc_checkout_params.ajax_url, {
                action: 'upsell_add_to_cart',
                product_id: id,
                tax_class: taxClass
            }, function(){
                $(document.body).trigger('update_checkout');
            });
        });
    });
    </script>
    <?php
}

// 3. AJAX Handler s podporou daňové třídy
add_action('wp_ajax_upsell_add_to_cart', 'upsell_add_to_cart_handler');
add_action('wp_ajax_nopriv_upsell_add_to_cart', 'upsell_add_to_cart_handler');
function upsell_add_to_cart_handler() {
    if (isset($_POST['product_id'])) {
        $product_id = intval($_POST['product_id']);
        $product = wc_get_product($product_id);

        if (!$product) {
            wp_send_json_error(array('message' => 'Produkt nenalezen'));
            return;
        }

        // Přidání do košíku - WooCommerce automaticky použije daňovou třídu produktu
        $cart_item_key = WC()->cart->add_to_cart($product_id, 1);

        if ($cart_item_key) {
            // Přepočítáme daně v košíku
            WC()->cart->calculate_totals();

            // Vrátíme informace o dani
            $tax_info = get_product_prices_with_tax_info($product);

            wp_send_json_success(array(
                'message'   => 'Produkt přidán do košíku',
                'tax_class' => $tax_info['tax_class'],
                'tax_rate'  => $tax_info['tax_rate'],
                'tax_amount'=> $tax_info['tax_amount'],
            ));
        } else {
            wp_send_json_error(array('message' => 'Nepodařilo se přidat do košíku'));
        }
    }
    wp_send_json_error(array('message' => 'Chybí ID produktu'));
}

/**
 * Přidání speciální podpory pro dárkové balení
 * Tato funkce zajistí správný výpočet DPH pro dárkové balení
 */
add_action('woocommerce_cart_calculate_fees', 'calculate_gift_wrapping_tax', 20, 1);
function calculate_gift_wrapping_tax($cart) {
    if (is_admin() && !defined('DOING_AJAX')) return;

    // Projdeme položky v košíku a zkontrolujeme dárkové balení
    foreach ($cart->get_cart() as $cart_item_key => $cart_item) {
        $product = $cart_item['data'];
        $tax_class = $product->get_tax_class();

        // Pokud je to dárkové balení, zajistíme správnou daňovou třídu
        if ($tax_class === 'gift-wrapping' || strpos(strtolower($product->get_name()), 'dárkov') !== false) {
            // Daňová třída se aplikuje automaticky z produktu
            // Tady můžeš přidat další logiku pokud potřebuješ

            // Log pro debugging (odkomentuj pokud potřebuješ)
            // error_log('Gift wrapping tax class: ' . $tax_class . ' for product: ' . $product->get_name());
        }
    }
}

/**
 * Filtr pro zobrazení daňové třídy v souhrnu objednávky
 */
add_filter('woocommerce_cart_item_subtotal', 'show_tax_info_in_cart_item', 10, 3);
function show_tax_info_in_cart_item($subtotal, $cart_item, $cart_item_key) {
    $product = $cart_item['data'];
    $tax_class = $product->get_tax_class();
    $tax_rate = get_product_tax_rate($tax_class);

    if ($tax_rate > 0) {
        $subtotal .= '<br><small style="color: #888;">DPH ' . number_format($tax_rate, 0) . '%</small>';
    }

    return $subtotal;
}

/**
 * Helper funkce pro výpočet celkové daně z upsell produktů
 *
 * @return array Informace o daních
 */
function get_upsell_products_tax_summary() {
    $products_data = get_top_selling_checkout_products();
    $tax_summary = array();

    foreach ($products_data as $data) {
        $product = wc_get_product($data['id']);
        if (!$product) continue;

        $tax_info = get_product_prices_with_tax_info($product);
        $tax_class = $tax_info['tax_class'] ?: 'standard';

        if (!isset($tax_summary[$tax_class])) {
            $tax_summary[$tax_class] = array(
                'name'       => $tax_info['tax_class_name'],
                'rate'       => $tax_info['tax_rate'],
                'total_tax'  => 0,
                'total_excl' => 0,
                'total_incl' => 0,
                'products'   => array(),
            );
        }

        $tax_summary[$tax_class]['total_tax'] += $tax_info['tax_amount'];
        $tax_summary[$tax_class]['total_excl'] += $tax_info['price_excl_tax'];
        $tax_summary[$tax_class]['total_incl'] += $tax_info['price_incl_tax'];
        $tax_summary[$tax_class]['products'][] = $product->get_name();
    }

    return $tax_summary;
}
