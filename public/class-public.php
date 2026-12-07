<?php
/** Public shortcodes, frontend rendering, assets, and booking submissions. */
if (!defined('ABSPATH')) {
    exit;
}

final class RIV_Public {
    public function __construct() {
        add_shortcode('reservas_alojamentos', [$this, 'shortcode_all']);
        add_shortcode('reserva_alojamento', [$this, 'shortcode_one']);
        add_action('wp_enqueue_scripts', [$this, 'register_assets']);
        add_action('wp_ajax_nopriv_riv_submit_request', [$this, 'submit_request']);
        add_action('wp_ajax_riv_submit_request', [$this, 'submit_request']);
    }

public function register_assets() {
        wp_register_style('riv-front', plugins_url('assets/reservas.css', dirname(__DIR__) . '/reservas-ical-vrbo.php'), [], '1.1.1');
        wp_register_script('riv-front', plugins_url('assets/reservas.js', dirname(__DIR__) . '/reservas-ical-vrbo.php'), [], '1.1.1', true);
        wp_localize_script('riv-front', 'RIVData', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('riv_submit_request'),
            'strings' => ['choose' => 'Selecionar datas', 'sending' => 'A enviar…'],
        ]);
    }

public function shortcode_all($atts = []) {
        $s = RIV_Settings::get(); $html = '<div class="riv-properties">';
        for ($i=1; $i<=3; $i++) $html .= $this->render_property($i, $s['properties'][$i]);
        return $html . '</div>';
    }

public function shortcode_one($atts = []) {
        $atts = shortcode_atts(['id' => 1], $atts);
        $id = absint($atts['id']);
        if ($id < 1 || $id > 3) return '<p>O alojamento indicado não existe.</p>';
        $s = RIV_Settings::get();
        return $this->render_property($id, $s['properties'][$id]);
    }

private function render_property($id, $p) {
        wp_enqueue_style('riv-front'); wp_enqueue_script('riv-front');
        $blocked = get_option('riv_blocked_dates', []);
        $dates = $blocked[$id]['dates'] ?? [];
        // Requests pending or confirmed on this site also reserve dates against duplicate site requests.
        $local = $this->local_blocked_dates($id);
        $dates = array_values(array_unique(array_merge($dates, $local)));
        $today = current_time('Y-m-d');
        ob_start(); ?>
        <section class="riv-property" data-property="<?php echo esc_attr($id); ?>" data-blocked="<?php echo esc_attr(wp_json_encode($dates)); ?>" data-min-nights="<?php echo esc_attr(max(1, (int)$p['min_nights'])); ?>" data-today="<?php echo esc_attr($today); ?>" data-seasons="<?php echo esc_attr(wp_json_encode($p['seasons'] ?? [])); ?>" data-price-notes="<?php echo esc_attr(wp_json_encode($p['price_notes'] ?? '')); ?>">
          <h3><?php echo esc_html($p['name']); ?></h3>
          <p class="riv-intro">Pedido de reserva sujeito a confirmação pelo proprietário.</p>
          <div class="riv-calendar-wrap">
            <div class="riv-calendar-head"><button type="button" class="riv-prev" aria-label="Mês anterior">‹</button><strong class="riv-month-label"></strong><button type="button" class="riv-next" aria-label="Mês seguinte">›</button></div>
            <div class="riv-weekdays"><span>Seg</span><span>Ter</span><span>Qua</span><span>Qui</span><span>Sex</span><span>Sáb</span><span>Dom</span></div>
            <div class="riv-days" role="group" aria-label="Escolha das datas"></div>
          </div>
          <p class="riv-date-summary">Selecione a data de entrada e depois a data de saída.</p>
          <div class="riv-pricing-summary" aria-live="polite"></div>
          <form class="riv-form">
            <input type="hidden" name="property_id" value="<?php echo esc_attr($id); ?>">
            <input type="hidden" name="checkin" value=""><input type="hidden" name="checkout" value="">
            <div class="riv-fields">
              <label>Nome completo<input name="name" required maxlength="120" autocomplete="name"></label>
              <label>E-mail<input type="email" name="email" required maxlength="190" autocomplete="email"></label>
              <label>Telefone<input name="phone" required maxlength="40" autocomplete="tel"></label>
              <label>Número de hóspedes<input type="number" name="guests" min="1" max="50" value="2" required></label>
              <label class="riv-full">Mensagem (opcional)<textarea name="message" rows="3" maxlength="2000"></textarea></label>
            </div>
            <label class="riv-consent"><input type="checkbox" name="consent" value="1" required> Autorizo a utilização destes dados para responder ao meu pedido de reserva.</label>
            <button type="submit" class="riv-submit" disabled>Enviar pedido de reserva</button>
            <div class="riv-feedback" aria-live="polite"></div>
            <p class="riv-privacy">O envio deste formulário não confirma a reserva nem implica qualquer pagamento.</p>
          </form>
        </section>
        <?php return ob_get_clean();
    }

private function local_blocked_dates($property_id) {
        $ids = get_posts(['post_type' => RIV_Reservas_iCal::CPT, 'post_status' => ['publish','pending','draft'], 'numberposts' => -1, 'fields' => 'ids', 'meta_query' => [
            ['key' => '_riv_property_id', 'value' => (string)$property_id],
            ['key' => '_riv_status', 'value' => ['pending','confirmed'], 'compare' => 'IN'],
        ]]);
        $dates = [];
        foreach ($ids as $id) {
            $in = get_post_meta($id, '_riv_checkin', true); $out = get_post_meta($id, '_riv_checkout', true);
            if (!$in || !$out) continue;
            try { $d = new DateTimeImmutable($in); $end = new DateTimeImmutable($out); }
            catch (Exception $e) { continue; }
            for ($guard=0; $d < $end && $guard<800; $guard++) { $dates[] = $d->format('Y-m-d'); $d = $d->modify('+1 day'); }
        }
        return array_values(array_unique($dates));
    }

public function submit_request() {
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'riv_submit_request')) wp_send_json_error(['message' => 'A sessão expirou. Atualize a página e tente novamente.'], 403);
        $id = absint($_POST['property_id'] ?? 0);
        if ($id < 1 || $id > 3) wp_send_json_error(['message' => 'Alojamento inválido.'], 400);
        $s = RIV_Settings::get(); $p = $s['properties'][$id] ?? RIV_Settings::defaults()['properties'][$id];
        $name = sanitize_text_field(wp_unslash($_POST['name'] ?? ''));
        $email = sanitize_email(wp_unslash($_POST['email'] ?? ''));
        $phone = sanitize_text_field(wp_unslash($_POST['phone'] ?? ''));
        $guests = absint($_POST['guests'] ?? 0);
        $message = sanitize_textarea_field(wp_unslash($_POST['message'] ?? ''));
        $in = sanitize_text_field(wp_unslash($_POST['checkin'] ?? ''));
        $out = sanitize_text_field(wp_unslash($_POST['checkout'] ?? ''));
        if (!isset($_POST['consent']) || sanitize_text_field(wp_unslash($_POST['consent'])) !== '1') {
            wp_send_json_error(['message' => 'You must consent to the use of your data to receive a reply.'], 400);
        }

        // Refresh stale feeds before validating against the latest successful snapshot.
        $all = get_option('riv_blocked_dates', []);
        $last = strtotime($all[$id]['synced'] ?? '2000-01-01');
        if (!$last || time() - $last > 6 * HOUR_IN_SECONDS) {
            RIV_Calendar_Sync::sync_all();
        }
        $all = get_option('riv_blocked_dates', []);
        $blocked = $all[$id]['dates'] ?? [];

        $post_id = RIV_Booking_Manager::create_request($id, $p, [
            'name' => $name,
            'email' => $email,
            'phone' => $phone,
            'guests' => $guests,
            'message' => $message,
            'checkin' => $in,
            'checkout' => $out,
        ], $blocked);

        if (is_wp_error($post_id)) {
            $status = in_array($post_id->get_error_code(), ['dates_unavailable'], true) ? 409 : 400;
            if ($post_id->get_error_code() === 'booking_busy') {
                $status = 429;
            }
            wp_send_json_error(['message' => $post_id->get_error_message()], $status);
        }

        $pricing_total = (float) get_post_meta($post_id, '_riv_total', true);
        $pricing_breakdown = (string) get_post_meta($post_id, '_riv_price_breakdown', true);
        $nights = (int) ((new DateTimeImmutable($in, wp_timezone()))->diff(new DateTimeImmutable($out, wp_timezone()))->days);
        $to = is_email($p['email']) ? $p['email'] : get_option('admin_email');
        $subject = 'Novo pedido de reserva — ' . $p['name'];
        $notes_text = trim($p['price_notes'] ?? '');
        $body = "Recebeu um novo pedido de reserva sujeito a confirmação.\n\nAlojamento: {$p['name']}\nEntrada: {$in}\nSaída: {$out}\nNoites: {$nights}\nHóspedes: {$guests}\n\nPreço estimado: " . number_format_i18n($pricing_total, 2) . " €\n" . $pricing_breakdown . ($notes_text ? "\n\nInformações/condições apresentadas ao cliente:\n{$notes_text}" : '') . "\n\nNome: {$name}\nE-mail: {$email}\nTelefone: {$phone}\nMensagem: {$message}\n\nEstado: Pendente de confirmação.\nGerir pedidos no painel WordPress > Pedidos de reserva.";
        $headers = ['Content-Type: text/plain; charset=UTF-8', 'Reply-To: ' . $name . ' <' . $email . '>'];
        $sent = wp_mail($to, $subject, $body, $headers);
        // Send a receipt to the customer without implying confirmation.
        $customer_sent = wp_mail($email, 'Recebemos o seu pedido de reserva', "Olá {$name},\n\nRecebemos o seu pedido para {$p['name']} de {$in} a {$out}. A reserva ainda não está confirmada. O proprietário entrará em contacto consigo.\n\nPreço estimado: " . number_format_i18n($pricing_total, 2) . " €\n" . $pricing_breakdown . ($notes_text ? "\n\nInformações/condições:\n{$notes_text}" : '') . "\n\nObrigado.", ['Content-Type: text/plain; charset=UTF-8']);
        if (!$sent) error_log('Reservas iCal: não foi possível enviar notificação ao proprietário (pedido #' . $post_id . ').');
        if (!$customer_sent) error_log('Reservas iCal: não foi possível enviar confirmação ao cliente (pedido #' . $post_id . ').');
        wp_send_json_success(['message' => 'Pedido enviado com sucesso. Total estimado: ' . number_format_i18n($pricing_total, 2) . ' €. A reserva fica sujeita a confirmação; o proprietário entrará em contacto consigo.']);
    }
}
