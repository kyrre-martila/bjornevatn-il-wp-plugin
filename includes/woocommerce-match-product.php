<?php
/** Quarantined reference: deliberately unreachable, including direct includes. */
if ( false ) {

if (!defined('ABSPATH')) {
    exit;
}

function bil_wp_register_wc_match_product_hooks(): void {
    if (!class_exists('WooCommerce')) {
        return;
    }

    add_action('woocommerce_before_add_to_cart_button', 'bil_wp_wc_match_render_dropdown');
    add_action('woocommerce_before_add_to_cart_button', 'bil_wp_wc_match_render_attendee_fields', 20);
    add_filter('woocommerce_add_to_cart_validation', 'bil_wp_wc_match_validate_selection', 10, 2);
    add_filter('woocommerce_add_to_cart_validation', 'bil_wp_wc_match_validate_attendee_names', 20, 2);
    add_filter('woocommerce_add_cart_item_data', 'bil_wp_wc_match_add_cart_item_data', 10, 2);
    add_filter('woocommerce_get_item_data', 'bil_wp_wc_match_render_cart_item_data', 10, 2);
    add_action('woocommerce_checkout_create_order_line_item', 'bil_wp_wc_match_add_order_item_meta', 10, 4);
    add_action('woocommerce_checkout_process', 'bil_wp_wc_match_validate_active_matches');
}

function bil_wp_wc_match_get_product_id(): int {
    static $product_id = null;

    if ($product_id !== null) {
        return $product_id;
    }

    if (!function_exists('wc_get_product_id_by_sku')) {
        $product_id = 0;
        return $product_id;
    }

    $product_id = (int) wc_get_product_id_by_sku('BIL-MATCH');

    return $product_id;
}

function bil_wp_wc_match_get_available_matches(): array {
    $posts = bil_wp_get_active_match_sales();
    if (!$posts) {
        return [];
    }

    $matches = [];
    foreach ($posts as $post) {
        if (!$post instanceof WP_Post) {
            continue;
        }

        $matches[] = [
            'id' => (int) $post->ID,
            'time' => get_post_meta($post->ID, BIL_META_MS_TIME, true),
            'place' => get_post_meta($post->ID, BIL_META_MS_PLACE, true),
            'home' => get_post_meta($post->ID, BIL_META_MS_HOME, true),
            'away' => get_post_meta($post->ID, BIL_META_MS_AWAY, true),
        ];
    }

    return $matches;
}

function bil_wp_wc_match_format_label(int $match_id): string {
    $home = (string) get_post_meta($match_id, BIL_META_MS_HOME, true);
    $away = (string) get_post_meta($match_id, BIL_META_MS_AWAY, true);
    $time = (string) get_post_meta($match_id, BIL_META_MS_TIME, true);
    $place = (string) get_post_meta($match_id, BIL_META_MS_PLACE, true);

    $match_name = trim($home . ' – ' . $away);
    if ($home === '' && $away === '') {
        $match_name = (string) get_the_title($match_id);
    }

    $formatted_time = bil_wp_wc_match_format_time($time);
    $label = $match_name !== '' ? $match_name : '';
    if ($formatted_time !== '') {
        $label = $label !== '' ? $label . ' (' . $formatted_time . ')' : $formatted_time;
    }

    if ($place !== '') {
        $label = $label !== '' ? $label . ' – ' . $place : $place;
    }

    return $label;
}

function bil_wp_wc_match_is_valid_match(int $match_id): bool {
    $post = get_post($match_id);
    if (!$post || $post->post_type !== BIL_CPT_MATCH_SALE || $post->post_status !== 'publish') {
        return false;
    }

    return bil_wp_is_sales_active($match_id);
}

function bil_wp_wc_match_render_dropdown(): void {
    if (!is_product()) {
        return;
    }

    global $product;
    if (!$product instanceof WC_Product) {
        return;
    }

    $target_product_id = bil_wp_wc_match_get_product_id();
    if (!$target_product_id || $product->get_id() !== $target_product_id) {
        return;
    }

    $matches = bil_wp_wc_match_get_available_matches();
    if (!$matches) {
        echo '<p class="bil-wp-match-unavailable">Ingen kamper er tilgjengelige for billettsalg akkurat nå.</p>';
        echo '<script>(function(){var form=document.querySelector("form.cart");if(!form){return;}var button=form.querySelector("button[type=submit], input[type=submit]");if(button){button.disabled=true;button.classList.add("disabled");}})();</script>';
        return;
    }

    echo '<div class="bil-wp-match-picker">';
    echo '<label for="bil_billettsalg_kamp_id">Velg kamp</label>';
    echo '<select name="bil_billettsalg_kamp_id" id="bil_billettsalg_kamp_id" required>';
    echo '<option value="">Velg kamp</option>';

    foreach ($matches as $match) {
        $match_id = (int) $match['id'];
        $label = bil_wp_wc_match_format_label($match_id);
        printf(
            '<option value="%1$d">%2$s</option>',
            $match_id,
            esc_html($label)
        );
    }

    echo '</select>';
    echo '</div>';
}

function bil_wp_wc_match_render_attendee_fields(): void {
    if (!is_product()) {
        return;
    }

    global $product;
    if (!$product instanceof WC_Product) {
        return;
    }

    $target_product_id = bil_wp_wc_match_get_product_id();
    if (!$target_product_id || $product->get_id() !== $target_product_id) {
        return;
    }

    echo '<div class="bil-wp-match-attendee-fields">';
    echo '<label>Navn på billettene</label>';
    echo '<div id="bil-wp-attendee-fields"></div>';
    echo '</div>';

    echo '<script>';
    echo '(function(){';
    echo 'var form=document.querySelector("form.cart");';
    echo 'if(!form){return;}';
    echo 'var qtyInput=form.querySelector("input.qty");';
    echo 'var wrapper=document.getElementById("bil-wp-attendee-fields");';
    echo 'if(!qtyInput||!wrapper){return;}';
    echo 'function renderNavnefelt(qty){';
    echo 'qty=parseInt(qty,10);';
    echo 'if(!qty||qty<1){qty=1;}';
    echo 'wrapper.innerHTML="";';
    echo 'for(var i=1;i<=qty;i++){';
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

function bil_wp_wc_match_validate_selection(bool $passed, int $product_id): bool {
    $target_product_id = bil_wp_wc_match_get_product_id();
    if (!$target_product_id || $product_id !== $target_product_id) {
        return $passed;
    }

    $match_id = isset($_POST['bil_billettsalg_kamp_id']) ? absint($_POST['bil_billettsalg_kamp_id']) : 0;
    if (!$match_id) {
        wc_add_notice('Du må velge en kamp.', 'error');
        return false;
    }

    if (!bil_wp_wc_match_is_valid_match($match_id)) {
        wc_add_notice('Valgt kamp er ikke tilgjengelig for billettsalg. Velg en annen kamp.', 'error');
        return false;
    }

    return $passed;
}

function bil_wp_wc_match_validate_attendee_names(bool $passed, int $product_id): bool {
    if (!$passed) {
        return false;
    }

    $target_product_id = bil_wp_wc_match_get_product_id();
    if (!$target_product_id || $product_id !== $target_product_id) {
        return $passed;
    }

    $quantity = isset($_POST['quantity']) ? absint($_POST['quantity']) : 1;
    if ($quantity < 1) {
        $quantity = 1;
    }

    $names = bil_wp_wc_match_collect_attendee_names_from_post($quantity);
    for ($index = 1; $index <= $quantity; $index++) {
        if (!isset($names[$index - 1]) || $names[$index - 1] === '') {
            wc_add_notice(sprintf('Du må fylle inn navn for billett %d.', $index), 'error');
            return false;
        }
    }

    return $passed;
}

function bil_wp_wc_match_add_cart_item_data(array $cart_item_data, int $product_id): array {
    $target_product_id = bil_wp_wc_match_get_product_id();
    if (!$target_product_id || $product_id !== $target_product_id) {
        return $cart_item_data;
    }

    $match_id = isset($_POST['bil_billettsalg_kamp_id']) ? absint($_POST['bil_billettsalg_kamp_id']) : 0;
    if (!$match_id) {
        return $cart_item_data;
    }

    $quantity = isset($_POST['quantity']) ? absint($_POST['quantity']) : 1;
    if ($quantity < 1) {
        $quantity = 1;
    }

    $attendee_names = bil_wp_wc_match_collect_attendee_names_from_post($quantity);
    $match_key = (string) get_post_meta($match_id, BIL_META_MS_MATCH_KEY, true);

    $cart_item_data['bil_billettsalg_kamp_id'] = $match_id;
    if ($match_key !== '') {
        $cart_item_data['bil_match_key'] = $match_key;
    }
    $cart_item_data['billett_navn_array'] = $attendee_names;
    $cart_item_data['unique_key'] = md5($match_id . '-' . $match_key . '-' . wp_json_encode($attendee_names) . '-' . wp_rand());

    return $cart_item_data;
}

function bil_wp_wc_match_render_cart_item_data(array $item_data, array $cart_item): array {
    if (empty($cart_item['bil_billettsalg_kamp_id'])) {
        return $item_data;
    }

    $match_id = (int) $cart_item['bil_billettsalg_kamp_id'];
    $label = bil_wp_wc_match_format_label($match_id);
    if ($label === '') {
        return $item_data;
    }

    $item_data[] = [
        'key' => 'Kamp',
        'value' => $label,
    ];

    if (!empty($cart_item['billett_navn_array']) && is_array($cart_item['billett_navn_array'])) {
        $names = array_values(array_map('bil_wp_wc_match_sanitize_attendee_name', $cart_item['billett_navn_array']));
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

function bil_wp_wc_match_add_order_item_meta(WC_Order_Item_Product $item, string $cart_item_key, array $values, WC_Order $order): void {
    if (empty($values['bil_billettsalg_kamp_id'])) {
        return;
    }

    $match_id = (int) $values['bil_billettsalg_kamp_id'];
    $label = bil_wp_wc_match_format_label($match_id);

    $item->add_meta_data('billettsalg_kamp_id', $match_id, true);
    if (!empty($values['bil_match_key'])) {
        $item->add_meta_data('bil_match_key', $values['bil_match_key'], true);
    }
    if ($label !== '') {
        $item->add_meta_data('bil_match_label', $label, true);
        $item->add_meta_data('Kamp', $label, true);
    }

    if (!empty($values['billett_navn_array']) && is_array($values['billett_navn_array'])) {
        $names = array_values(array_filter(array_map('bil_wp_wc_match_sanitize_attendee_name', $values['billett_navn_array']), static function (string $name): bool {
            return $name !== '';
        }));

        if ($names) {
            $item->add_meta_data('Navn på eier', $names, true);
        }
    }
}

function bil_wp_wc_match_collect_attendee_names_from_post(int $quantity): array {
    $names = [];

    for ($index = 1; $index <= $quantity; $index++) {
        $field_key = 'billett_navn_' . $index;
        $raw_value = isset($_POST[$field_key]) ? wp_unslash($_POST[$field_key]) : '';
        $names[] = bil_wp_wc_match_sanitize_attendee_name($raw_value);
    }

    return $names;
}

function bil_wp_wc_match_sanitize_attendee_name(string $name): string {
    return sanitize_text_field(trim($name));
}

function bil_wp_wc_match_get_current_time_string(): string {
    $timestamp = current_time('timestamp');
    return wp_date('Y-m-d H:i:s', $timestamp);
}

function bil_wp_wc_match_parse_time(string $time): ?int {
    if ($time === '') {
        return null;
    }

    $timezone = wp_timezone();
    $date = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $time, $timezone);
    if (!$date) {
        return null;
    }

    return $date->getTimestamp();
}

function bil_wp_wc_match_format_time(string $time): string {
    $timestamp = bil_wp_wc_match_parse_time($time);
    if ($timestamp === null) {
        return '';
    }

    return wp_date('d.m.Y H:i', $timestamp, wp_timezone());
}

function bil_wp_wc_match_validate_active_matches(): void {
    $target_product_id = bil_wp_wc_match_get_product_id();
    if (!$target_product_id || !function_exists('WC')) {
        return;
    }

    $cart = WC()->cart;
    if (!$cart) {
        return;
    }

    foreach ($cart->get_cart() as $cart_item) {
        if (empty($cart_item['product_id']) || (int) $cart_item['product_id'] !== $target_product_id) {
            continue;
        }

        if (empty($cart_item['bil_billettsalg_kamp_id'])) {
            continue;
        }

        $match_id = (int) $cart_item['bil_billettsalg_kamp_id'];
        if (!$match_id || !bil_wp_is_sales_active($match_id)) {
            wc_add_notice('Valgt kamp er ikke lenger tilgjengelig. Fjern varen og velg på nytt.', 'error');
            return;
        }
    }
}

}
