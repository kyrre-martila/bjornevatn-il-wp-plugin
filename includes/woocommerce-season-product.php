<?php
/** Quarantined reference: deliberately unreachable, including direct includes. */
if ( false ) {

if (!defined('ABSPATH')) {
    exit;
}

function bil_wp_register_wc_season_product_hooks(): void {
    if (!class_exists('WooCommerce')) {
        return;
    }

    add_action('woocommerce_before_add_to_cart_button', 'bil_wp_wc_season_render_picker');
    add_action('woocommerce_before_add_to_cart_button', 'bil_wp_wc_season_render_attendee_fields', 20);
    add_filter('woocommerce_add_to_cart_validation', 'bil_wp_wc_season_validate_selection', 10, 2);
    add_filter('woocommerce_add_to_cart_validation', 'bil_wp_wc_season_validate_attendee_names', 20, 2);
    add_filter('woocommerce_add_cart_item_data', 'bil_wp_wc_season_add_cart_item_data', 10, 2);
    add_filter('woocommerce_get_item_data', 'bil_wp_wc_season_render_cart_item_data', 10, 2);
    add_action('woocommerce_checkout_create_order_line_item', 'bil_wp_wc_season_add_order_item_meta', 10, 4);
}

function bil_wp_wc_season_get_product_id(): int {
    static $product_id = null;

    if ($product_id !== null) {
        return $product_id;
    }

    if (!function_exists('wc_get_product_id_by_sku')) {
        $product_id = 0;
        return $product_id;
    }

    $product_id = (int) wc_get_product_id_by_sku('BIL-SEASON');

    return $product_id;
}

function bil_wp_wc_season_get_current_year(): int {
    $option_value = get_option(BIL_OPT_SEASON_YEAR_CURRENT, 0);
    $current_year = is_numeric($option_value) ? (int) $option_value : 0;
    if ($current_year <= 0) {
        $current_year = (int) wp_date('Y', current_time('timestamp'));
    }

    return $current_year;
}

function bil_wp_wc_season_get_available_years(): array {
    $current_year = bil_wp_wc_season_get_current_year();
    $next_enabled = (int) get_option(BIL_OPT_SEASON_YEAR_NEXT_ENABLED, 0) === 1;

    $years = [$current_year];
    if ($next_enabled) {
        $years[] = $current_year + 1;
    }

    return $years;
}

function bil_wp_wc_season_render_picker(): void {
    if (!is_product()) {
        return;
    }

    global $product;
    if (!$product instanceof WC_Product) {
        return;
    }

    $target_product_id = bil_wp_wc_season_get_product_id();
    if (!$target_product_id || $product->get_id() !== $target_product_id) {
        return;
    }

    $years = bil_wp_wc_season_get_available_years();
    if (!$years) {
        return;
    }

    $selected_year = isset($_POST['bil_season_year']) ? absint($_POST['bil_season_year']) : 0;
    $current_year = $years[0];
    $next_year = $current_year + 1;

    echo '<div class="bil-wp-season-picker">';
    echo '<label>Velg sesong</label>';
    foreach ($years as $year) {
        $label = sprintf('Sesong %d', $year);
        if ($year === $next_year && count($years) > 1) {
            $label .= ' (forhåndssalg)';
        }

        printf(
            '<p class="form-row"><label><input type="radio" name="bil_season_year" value="%1$d" %2$s> %3$s</label></p>',
            (int) $year,
            checked($selected_year, $year, false),
            esc_html($label)
        );
    }
    echo '</div>';
}

function bil_wp_wc_season_render_attendee_fields(): void {
    if (!is_product()) {
        return;
    }

    global $product;
    if (!$product instanceof WC_Product) {
        return;
    }

    $target_product_id = bil_wp_wc_season_get_product_id();
    if (!$target_product_id || $product->get_id() !== $target_product_id) {
        return;
    }

    echo '<div class="bil-wp-season-attendee-fields">';
    echo '<label>Navn på billettene</label>';
    echo '<div id="bil-wp-season-attendee-fields"></div>';
    echo '</div>';

    echo '<script>';
    echo '(function(){';
    echo 'var form=document.querySelector("form.cart");';
    echo 'if(!form){return;}';
    echo 'var qtyInput=form.querySelector("input.qty");';
    echo 'var wrapper=document.getElementById("bil-wp-season-attendee-fields");';
    echo 'if(!qtyInput||!wrapper){return;}';
    echo 'function renderNavnefelt(qty){';
    echo 'qty=parseInt(qty,10);';
    echo 'if(!qty||qty<1){qty=1;}';
    echo 'wrapper.innerHTML="";';
    echo 'for(var i=1;i<=qty;i++){' ;
    echo 'var row=document.createElement("p");';
    echo 'row.className="form-row form-row-wide";';
    echo 'var label=document.createElement("label");';
    echo 'label.setAttribute("for","billett_navn_"+i);';
    echo 'label.textContent="Navn "+i;';
    echo 'var input=document.createElement("input");';
    echo 'input.type="text";';
    echo 'input.id="billett_navn_"+i;';
    echo 'input.name="billett_navn_"+i;';
    echo 'input.required=true;';
    echo 'input.className="input-text";';
    echo 'row.appendChild(label);';
    echo 'row.appendChild(input);';
    echo 'wrapper.appendChild(row);';
    echo '}';
    echo '}';
    echo 'renderNavnefelt(qtyInput.value);';
    echo 'qtyInput.addEventListener("change",function(){renderNavnefelt(this.value);});';
    echo 'qtyInput.addEventListener("input",function(){renderNavnefelt(this.value);});';
    echo '})();';
    echo '</script>';
}

function bil_wp_wc_season_validate_selection(bool $passed, int $product_id): bool {
    $target_product_id = bil_wp_wc_season_get_product_id();
    if (!$target_product_id || $product_id !== $target_product_id) {
        return $passed;
    }

    $selected_year = isset($_POST['bil_season_year']) ? absint($_POST['bil_season_year']) : 0;
    if (!$selected_year) {
        wc_add_notice('Velg sesong før du legger sesongkortet i handlekurven.', 'error');
        return false;
    }

    if (!bil_wp_wc_season_is_valid_year($selected_year)) {
        wc_add_notice('Valgt sesong er ikke tilgjengelig. Velg en gyldig sesong.', 'error');
        return false;
    }

    return $passed;
}

function bil_wp_wc_season_validate_attendee_names(bool $passed, int $product_id): bool {
    if (!$passed) {
        return false;
    }

    $target_product_id = bil_wp_wc_season_get_product_id();
    if (!$target_product_id || $product_id !== $target_product_id) {
        return $passed;
    }

    $quantity = isset($_POST['quantity']) ? absint($_POST['quantity']) : 1;
    if ($quantity < 1) {
        $quantity = 1;
    }

    $names = bil_wp_wc_season_collect_attendee_names_from_post($quantity);
    for ($index = 1; $index <= $quantity; $index++) {
        if (!isset($names[$index - 1]) || $names[$index - 1] === '') {
            wc_add_notice(sprintf('Du må fylle inn navn for billett %d.', $index), 'error');
            return false;
        }
    }

    return $passed;
}

function bil_wp_wc_season_add_cart_item_data(array $cart_item_data, int $product_id): array {
    $target_product_id = bil_wp_wc_season_get_product_id();
    if (!$target_product_id || $product_id !== $target_product_id) {
        return $cart_item_data;
    }

    $selected_year = isset($_POST['bil_season_year']) ? absint($_POST['bil_season_year']) : 0;
    if (!$selected_year || !bil_wp_wc_season_is_valid_year($selected_year)) {
        return $cart_item_data;
    }

    $quantity = isset($_POST['quantity']) ? absint($_POST['quantity']) : 1;
    if ($quantity < 1) {
        $quantity = 1;
    }

    $attendee_names = bil_wp_wc_season_collect_attendee_names_from_post($quantity);

    $cart_item_data['bil_season_year'] = $selected_year;
    $cart_item_data['billett_navn_array'] = $attendee_names;
    $cart_item_data['unique_key'] = md5($selected_year . '-' . wp_json_encode($attendee_names) . '-' . wp_rand());

    return $cart_item_data;
}

function bil_wp_wc_season_render_cart_item_data(array $item_data, array $cart_item): array {
    if (!empty($cart_item['bil_season_year'])) {
        $year = (int) $cart_item['bil_season_year'];
        $item_data[] = [
            'key' => 'Sesong',
            'value' => sprintf('Sesong %d', $year),
        ];
    }

    if (!empty($cart_item['billett_navn_array']) && is_array($cart_item['billett_navn_array'])) {
        $names = array_values(array_map('bil_wp_wc_season_sanitize_attendee_name', $cart_item['billett_navn_array']));
        foreach ($names as $index => $name) {
            if ($name === '') {
                continue;
            }

            $item_data[] = [
                'key' => sprintf('Navn %d', $index + 1),
                'value' => $name,
            ];
        }
    }

    return $item_data;
}

function bil_wp_wc_season_add_order_item_meta(WC_Order_Item_Product $item, string $cart_item_key, array $values, WC_Order $order): void {
    if (empty($values['bil_season_year'])) {
        return;
    }

    $season_year = (int) $values['bil_season_year'];
    $item->add_meta_data('bil_season_year', $season_year, true);
    $item->add_meta_data('Sesong', sprintf('Sesong %d', $season_year), true);

    if (!empty($values['billett_navn_array']) && is_array($values['billett_navn_array'])) {
        $names = array_values(array_filter(array_map('bil_wp_wc_season_sanitize_attendee_name', $values['billett_navn_array']), static function (string $name): bool {
            return $name !== '';
        }));

        if ($names) {
            $item->add_meta_data('Navn på eier', $names, true);
        }
    }
}

function bil_wp_wc_season_collect_attendee_names_from_post(int $quantity): array {
    $names = [];

    for ($index = 1; $index <= $quantity; $index++) {
        $field_key = 'billett_navn_' . $index;
        $raw_value = isset($_POST[$field_key]) ? wp_unslash($_POST[$field_key]) : '';
        $names[] = bil_wp_wc_season_sanitize_attendee_name($raw_value);
    }

    return $names;
}

function bil_wp_wc_season_sanitize_attendee_name(string $name): string {
    return sanitize_text_field(trim($name));
}

function bil_wp_wc_season_is_valid_year(int $year): bool {
    $years = bil_wp_wc_season_get_available_years();

    return in_array($year, $years, true);
}

}
