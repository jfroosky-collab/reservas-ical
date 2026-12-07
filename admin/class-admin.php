<?php
/** WordPress administration screens and booking management actions. */
if (!defined('ABSPATH')) { exit; }

final class RIV_Admin {
    public function __construct() {
        add_action('admin_menu', [$this, 'admin_menu']);
        add_action('admin_init', [$this, 'register_settings']);
        add_action('admin_post_riv_sync_now', [$this, 'sync_now']);
        add_action('admin_post_riv_update_status', [$this, 'update_status']);
        add_filter('manage_' . RIV_Reservas_iCal::CPT . '_posts_columns', [$this, 'request_columns']);
        add_action('manage_' . RIV_Reservas_iCal::CPT . '_posts_custom_column', [$this, 'request_column_content'], 10, 2);
    }

public function admin_menu() {
        add_options_page('Reservas iCal', 'Reservas iCal', 'manage_options', 'riv-settings', [$this, 'settings_page']);
    }

public function register_settings() {
        register_setting('riv_settings_group', RIV_Reservas_iCal::OPTION, [$this, 'sanitize_settings']);
    }

public function sanitize_settings($input) {
        return RIV_Settings::sanitize($input);
    }

public function settings_page() {
        if (!current_user_can('manage_options')) return;
        $s = RIV_Settings::get();
        $sync = get_option('riv_last_sync', []);
        ?>
        <div class="wrap"><h1>Reservas iCal</h1>
        <p>Configure os três alojamentos. Use o URL de exportação iCal fornecido pelo VRBO, não o URL público do anúncio.</p>
        <form method="post" action="options.php">
        <?php settings_fields('riv_settings_group'); ?>
        <table class="form-table"><tr><th scope="row">Sincronização</th><td>
        <label>Intervalo do WP-Cron: <select name="<?php echo esc_attr(RIV_Reservas_iCal::OPTION); ?>[sync_hours]">
        <?php foreach ([1,2,3,6,12,24] as $h): ?><option value="<?php echo $h; ?>" <?php selected((int)$s['sync_hours'], $h); ?>>A cada <?php echo $h; ?> hora(s)</option><?php endforeach; ?>
        </select></label><p class="description">O WP-Cron depende de visitas ao site; para maior regularidade, configure um cron real no alojamento.</p>
        </td></tr></table>
        <?php for ($i=1; $i<=3; $i++): $p = $s['properties'][$i]; ?>
        <hr><h2>Alojamento <?php echo $i; ?></h2><table class="form-table">
        <tr><th><label for="riv-name-<?php echo $i; ?>">Nome apresentado</label></th><td><input class="regular-text" id="riv-name-<?php echo $i; ?>" name="<?php echo esc_attr(RIV_Reservas_iCal::OPTION); ?>[properties][<?php echo $i; ?>][name]" value="<?php echo esc_attr($p['name']); ?>"></td></tr>
        <tr><th><label for="riv-ical-<?php echo $i; ?>">URL iCal do VRBO</label></th><td><input type="url" class="large-text" id="riv-ical-<?php echo $i; ?>" name="<?php echo esc_attr(RIV_Reservas_iCal::OPTION); ?>[properties][<?php echo $i; ?>][ical]" value="<?php echo esc_attr($p['ical']); ?>" placeholder="https://..."><p class="description">O URL deve ser acessível pelo servidor sem autenticação adicional.</p></td></tr>
        <tr><th><label for="riv-email-<?php echo $i; ?>">E-mail do proprietário</label></th><td><input type="email" class="regular-text" id="riv-email-<?php echo $i; ?>" name="<?php echo esc_attr(RIV_Reservas_iCal::OPTION); ?>[properties][<?php echo $i; ?>][email]" value="<?php echo esc_attr($p['email']); ?>"></td></tr>
        <tr><th><label for="riv-nights-<?php echo $i; ?>">Mínimo de noites</label></th><td><input type="number" min="1" max="60" name="<?php echo esc_attr(RIV_Reservas_iCal::OPTION); ?>[properties][<?php echo $i; ?>][min_nights]" value="<?php echo esc_attr($p['min_nights']); ?>"></td></tr>
        </table>
        <h3>Preços por época</h3>
        <p><label for="riv-price-notes-<?php echo $i; ?>"><strong>Mensagens e condições adicionais apresentadas ao cliente</strong></label></p>
        <textarea class="large-text" rows="5" id="riv-price-notes-<?php echo $i; ?>" name="<?php echo esc_attr(RIV_Reservas_iCal::OPTION); ?>[properties][<?php echo $i; ?>][price_notes]" placeholder="A este valor é aplicado:
- Desconto de 10% para estadias de 7 ou mais noites
- Taxa de limpeza: 90€
- Taxa Municipal Turística... "><?php echo esc_textarea($p['price_notes'] ?? ''); ?></textarea>
        <p class="description">Texto livre, específico deste alojamento. Aceita várias linhas e listas com hífen. É apresentado por baixo do cálculo do preço e não altera automaticamente o total.</p>
        <p class="description">Cada linha define um intervalo anual recorrente e o preço por noite. Formato das datas: MM-DD. Para épocas que atravessam o ano, por exemplo 26 Dez a 2 Jan, indique 12-26 até 01-02.</p>
        <table class="widefat striped riv-season-table" data-property="<?php echo $i; ?>"><thead><tr><th>Data de início (MM-DD)</th><th>Data de fim (MM-DD)</th><th>Preço por noite (€)</th><th></th></tr></thead><tbody>
        <?php $seasons = $p['seasons'] ?? []; foreach ($seasons as $j => $season): ?>
        <tr><td><input type="text" placeholder="01-03" name="<?php echo esc_attr(RIV_Reservas_iCal::OPTION); ?>[properties][<?php echo $i; ?>][seasons][<?php echo $j; ?>][start]" value="<?php echo esc_attr($season['start']); ?>"></td><td><input type="text" placeholder="02-05" name="<?php echo esc_attr(RIV_Reservas_iCal::OPTION); ?>[properties][<?php echo $i; ?>][seasons][<?php echo $j; ?>][end]" value="<?php echo esc_attr($season['end']); ?>"></td><td><input type="number" min="0" step="0.01" placeholder="110" name="<?php echo esc_attr(RIV_Reservas_iCal::OPTION); ?>[properties][<?php echo $i; ?>][seasons][<?php echo $j; ?>][price]" value="<?php echo esc_attr($season['price']); ?>"></td><td><button type="button" class="button riv-remove-season">Remover</button></td></tr>
        <?php endforeach; ?></tbody></table>
        <p><button type="button" class="button riv-add-season" data-property="<?php echo $i; ?>">Adicionar intervalo de preço</button></p>
        <?php endfor; ?>
        <?php submit_button('Guardar configurações'); ?></form>
        <hr><h2>Sincronização manual</h2><p>Última sincronização: <?php echo !empty($sync['time']) ? esc_html($sync['time']) : 'Ainda não sincronizado'; ?></p>
        <?php if (!empty($sync['messages'])) echo '<ul><li>' . implode('</li><li>', array_map('esc_html', $sync['messages'])) . '</li></ul>'; ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><input type="hidden" name="action" value="riv_sync_now"><?php wp_nonce_field('riv_sync_now'); ?><?php submit_button('Sincronizar agora', 'secondary'); ?></form>
        <h2>Shortcodes</h2><p>Mostrar os três alojamentos: <code>[reservas_alojamentos]</code></p><p>Mostrar apenas um alojamento: <code>[reserva_alojamento id="1"]</code> (usar id 1, 2 ou 3).</p>
        <hr>
        <h2>Exportação de calendários iCal</h2>
        <p>Utilize estes endereços para importar os pedidos de reserva deste website para o RentTools.IO ou outras plataformas compatíveis com iCal. Os links são privados; não os partilhe publicamente.</p>
        <table class="widefat striped" style="max-width:1000px;"><thead><tr><th>Alojamento</th><th>URL iCal de exportação</th></tr></thead><tbody>
        <?php foreach (RIV_Calendar_Export::get_feed_urls() as $property_id => $feed_url) : ?>
            <tr><td><strong><?php echo esc_html($s['properties'][$property_id]['name']); ?></strong></td><td><input type="text" readonly class="large-text" value="<?php echo esc_attr($feed_url); ?>" onclick="this.select();"></td></tr>
        <?php endforeach; ?>
        </tbody></table>
        <p class="description">São exportados os pedidos pendentes e confirmados deste alojamento. Os eventos importados de feeds externos não são reexportados.</p>
        <p><strong>Importante:</strong> os feeds iCal não são atualizados em tempo real. A disponibilidade deve ser novamente verificada antes de aceitar definitivamente qualquer pedido.</p>
        <script>
        document.addEventListener('click', function(e) {
          if (e.target.classList.contains('riv-add-season')) {
            var id=e.target.dataset.property, table=document.querySelector('.riv-season-table[data-property="'+id+'"] tbody');
            var index=table.querySelectorAll('tr').length, prefix='<?php echo esc_js(RIV_Reservas_iCal::OPTION); ?>[properties]['+id+'][seasons]['+index+']';
            var tr=document.createElement('tr');
            tr.innerHTML='<td><input type="text" placeholder="01-03" name="'+prefix+'[start]"></td><td><input type="text" placeholder="02-05" name="'+prefix+'[end]"></td><td><input type="number" min="0" step="0.01" placeholder="110" name="'+prefix+'[price]"></td><td><button type="button" class="button riv-remove-season">Remover</button></td>';
            table.appendChild(tr);
          }
          if (e.target.classList.contains('riv-remove-season')) e.target.closest('tr').remove();
        });
        </script>
        </div><?php
    }

public function sync_now() {
        if (!current_user_can('manage_options')) wp_die('Sem permissões.');
        check_admin_referer('riv_sync_now');
        RIV_Calendar_Sync::sync_all();
        wp_safe_redirect(add_query_arg(['page'=>'riv-settings','riv_synced'=>'1'], admin_url('options-general.php'))); exit;
    }

public function request_columns($columns) {
        return ['cb'=>$columns['cb'], 'title'=>'Pedido', 'riv_property'=>'Alojamento', 'riv_dates'=>'Datas', 'riv_contact'=>'Contacto', 'riv_status'=>'Estado', 'date'=>'Recebido'];
    }

public function request_column_content($column, $post_id) {
        if ($column === 'riv_property') echo esc_html(get_post_meta($post_id, '_riv_property_name', true));
        if ($column === 'riv_dates') echo esc_html(get_post_meta($post_id, '_riv_checkin', true) . ' → ' . get_post_meta($post_id, '_riv_checkout', true));
        if ($column === 'riv_contact') echo esc_html(get_post_meta($post_id, '_riv_email', true) . ' / ' . get_post_meta($post_id, '_riv_phone', true));
        if ($column === 'riv_status') {
            $status = get_post_meta($post_id, '_riv_status', true) ?: 'pending';
            echo esc_html(['pending'=>'Pendente','confirmed'=>'Confirmado','rejected'=>'Recusado'][$status] ?? $status);
            if (current_user_can('edit_post', $post_id)) {
                foreach (['confirmed'=>'Confirmar','rejected'=>'Recusar','pending'=>'Pendente'] as $v=>$label) {
                    echo ' <form class="riv-status-action" method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
                    echo '<input type="hidden" name="action" value="riv_update_status">';
                    echo '<input type="hidden" name="post_id" value="' . esc_attr($post_id) . '">';
                    echo '<input type="hidden" name="status" value="' . esc_attr($v) . '">';
                    wp_nonce_field('riv_status_' . $post_id);
                    echo '<button type="submit" class="button-link">' . esc_html($label) . '</button></form>';
                }
            }
        }
    }

public function update_status() {
        $id = absint($_POST['post_id'] ?? 0); $status = sanitize_key($_POST['status'] ?? '');
        if (!$id || !current_user_can('edit_post', $id) || !in_array($status, ['pending','confirmed','rejected'], true)) wp_die('Pedido inválido.');
        check_admin_referer('riv_status_'.$id);
        update_post_meta($id, '_riv_status', $status);
        wp_safe_redirect(admin_url('edit.php?post_type='.RIV_Reservas_iCal::CPT)); exit;
    }
}
