<?php
/**
 * Plugin Name: CCIA — Apoie o Centro Acadêmico
 * Description: Seção compacta de apoio, PIX opcional e contato institucional integrada à área O CCIA. Atualiza o antigo plugin Contato e Participação.
 * Version: 1.1.1
 * Author: CCIA — UFSCar Sorocaba
 * Text Domain: ccia-contato
 */
if (!defined('ABSPATH')) exit;

final class CCIA_Apoio {
    private const VERSION = '1.1.1';
    // Mesma chave da v1.0.0 para preservar os contatos já salvos.
    private const OPTION = 'ccia_contato_canais';

    public static function init(): void {
        add_action('admin_menu', [__CLASS__, 'menu']);
        add_action('admin_init', [__CLASS__, 'settings']);
        add_action('wp_enqueue_scripts', [__CLASS__, 'assets']);
        add_shortcode('ccia_apoio', [__CLASS__, 'shortcode']);
        // Mantém a página criada pela v1.0.0 funcional, mas não cria uma nova.
        add_shortcode('ccia_contato_participacao', [__CLASS__, 'shortcode']);
    }

    public static function defaults(): array {
        return [
            'email' => 'contato.ufsccia@gmail.com',
            'instagram' => 'https://www.instagram.com/bisao_vermelho/',
            'pix_chave' => '',
            'pix_recebedor' => '',
            'pix_descricao' => 'Contribuições voluntárias ajudam a viabilizar iniciativas e atividades da comunidade acadêmica.',
            'prestacao_url' => '',
        ];
    }
    public static function config(): array {
        $saved = get_option(self::OPTION, []);
        return array_merge(self::defaults(), is_array($saved) ? $saved : []);
    }
    public static function sanitize($input): array {
        $input = is_array($input) ? $input : [];
        $old = get_option(self::OPTION, []);
        $old = is_array($old) ? $old : [];
        // Preserva outros campos da versão anterior, sem reescrevê-los.
        $new = [
            'email' => sanitize_email((string) ($input['email'] ?? '')),
            'instagram' => esc_url_raw((string) ($input['instagram'] ?? ''), ['https', 'http']),
            'pix_chave' => sanitize_text_field((string) ($input['pix_chave'] ?? '')),
            'pix_recebedor' => sanitize_text_field((string) ($input['pix_recebedor'] ?? '')),
            'pix_descricao' => sanitize_textarea_field((string) ($input['pix_descricao'] ?? '')),
            'prestacao_url' => esc_url_raw((string) ($input['prestacao_url'] ?? ''), ['https', 'http']),
        ];
        // Um nome de recebedor é necessário para exibir a chave: ajuda a conferir o destino no banco.
        $new['pix_chave'] = substr($new['pix_chave'], 0, 160);
        $new['pix_recebedor'] = substr($new['pix_recebedor'], 0, 160);
        return array_merge($old, $new);
    }
    public static function menu(): void {
        add_menu_page('Apoie o CCIA', 'Apoie o CCIA', 'manage_options', 'ccia-contato', [__CLASS__, 'admin_page'], 'dashicons-heart', 27);
    }
    public static function settings(): void {
        register_setting('ccia_apoio_config', self::OPTION, [
            'type'=>'array', 'sanitize_callback'=>[__CLASS__, 'sanitize'], 'default'=>self::defaults(),
        ]);
    }
    public static function admin_page(): void {
        if (!current_user_can('manage_options')) wp_die('Acesso negado.');
        $c = self::config();
        ?>
        <div class="wrap"><h1>Apoie o CCIA</h1>
        <p>Configura a <strong>pequena seção de apoio</strong> dentro de <strong>O CCIA → Apoie o CCIA</strong>. Nada é cobrado ou enviado pelo site.</p>
        <form action="options.php" method="post">
          <?php settings_fields('ccia_apoio_config'); ?>
          <table class="form-table" role="presentation"><tbody>
            <tr><th><label for="ccia-apoio-email">E-mail institucional</label></th><td><input id="ccia-apoio-email" class="regular-text" type="email" name="<?php echo esc_attr(self::OPTION); ?>[email]" value="<?php echo esc_attr($c['email']); ?>"><p class="description">Para receber sugestões de colaboração.</p></td></tr>
            <tr><th><label for="ccia-apoio-instagram">Instagram</label></th><td><input id="ccia-apoio-instagram" class="regular-text" type="url" name="<?php echo esc_attr(self::OPTION); ?>[instagram]" value="<?php echo esc_attr($c['instagram']); ?>"></td></tr>
            <tr><th><label for="ccia-apoio-pix">Chave PIX pública para doações</label></th><td><input id="ccia-apoio-pix" class="regular-text" type="text" autocomplete="off" name="<?php echo esc_attr(self::OPTION); ?>[pix_chave]" value="<?php echo esc_attr($c['pix_chave']); ?>" maxlength="160"><p class="description">Deixe vazio para ocultar doações. Use somente uma chave autorizada pela gestão.</p></td></tr>
            <tr><th><label for="ccia-apoio-recebedor">Nome do recebedor PIX</label></th><td><input id="ccia-apoio-recebedor" class="regular-text" type="text" name="<?php echo esc_attr(self::OPTION); ?>[pix_recebedor]" value="<?php echo esc_attr($c['pix_recebedor']); ?>" maxlength="160"><p class="description">Informe o nome que deve aparecer na confirmação do banco. A doação só aparece quando chave e recebedor estiverem preenchidos.</p></td></tr>
            <tr><th><label for="ccia-apoio-texto">Como as contribuições ajudam</label></th><td><textarea id="ccia-apoio-texto" rows="3" class="large-text" name="<?php echo esc_attr(self::OPTION); ?>[pix_descricao]"><?php echo esc_textarea($c['pix_descricao']); ?></textarea></td></tr>
            <tr><th><label for="ccia-apoio-prestacao">Link da prestação de contas (opcional)</label></th><td><input id="ccia-apoio-prestacao" class="regular-text" type="url" name="<?php echo esc_attr(self::OPTION); ?>[prestacao_url]" value="<?php echo esc_attr($c['prestacao_url']); ?>"><p class="description">Informe apenas se existir uma página pública real; nenhum link é inventado.</p></td></tr>
          </tbody></table>
          <?php submit_button('Salvar seção de apoio'); ?>
        </form>
        <p><strong>Observação:</strong> a V1.0.0 criava uma página separada de contato. Esta versão não precisa dela. Se a página <code>/contato-e-participacao/</code> já existir, você pode colocá-la como rascunho em <strong>Páginas</strong>, após conferir que ninguém está usando o endereço.</p>
        <p>É possível também inserir a seção em uma página WordPress usando o shortcode <code>[ccia_apoio]</code>.</p>
        </div>
        <?php
    }

    public static function shortcode(): string {
        $c = self::config();
        $email = is_email($c['email']) ? (string)$c['email'] : '';
        $pix = trim((string)$c['pix_chave']);
        $receiver = trim((string)$c['pix_recebedor']);
        $has_pix = ($pix !== '' && $receiver !== '');
        ob_start(); ?>
        <div class="ccia-apoio" aria-label="Formas de apoiar o CCIA">
          <div class="ccia-apoio-main">
            <span class="ccia-apoio-eyebrow">CONSTRUA COM A GENTE</span>
            <h3>Apoie o Centro Acadêmico<span>.</span></h3>
            <p>O CCIA é feito por estudantes. Você pode fortalecer nossas atividades com uma doação voluntária ou contribuindo com ideias e projetos.</p>
            <?php if ($has_pix): ?>
              <p class="ccia-apoio-purpose"><?php echo esc_html($c['pix_descricao']); ?></p>
            <?php else: ?>
              <p class="ccia-apoio-note">Doações por PIX serão disponibilizadas quando a gestão cadastrar uma chave institucional autorizada.</p>
            <?php endif; ?>
          </div>
          <div class="ccia-apoio-actions">
            <?php if ($has_pix): ?>
              <div class="ccia-apoio-pix">
                <span class="ccia-apoio-small">DOAÇÃO VOLUNTÁRIA VIA PIX</span>
                <strong><?php echo esc_html($receiver); ?></strong>
                <div class="ccia-apoio-key-row"><code><?php echo esc_html($pix); ?></code><button type="button" class="ccia-apoio-copy" data-ccia-pix="<?php echo esc_attr($pix); ?>">Copiar chave PIX</button></div>
                <small>Confira o nome do recebedor no aplicativo do banco antes de confirmar a transferência.</small>
              </div>
            <?php endif; ?>
            <div class="ccia-apoio-links">
              <?php if ($email): ?><a class="ccia-apoio-primary" href="<?php echo esc_url('mailto:'.$email.'?subject='.rawurlencode('CCIA — Quero contribuir')); ?>">Quero contribuir de outra forma <span aria-hidden="true">↗</span></a><?php endif; ?>
              <?php if ($c['instagram']): ?><a class="ccia-apoio-secondary" href="<?php echo esc_url($c['instagram']); ?>" target="_blank" rel="noopener noreferrer">Acompanhar o CCIA <span aria-hidden="true">↗</span></a><?php endif; ?>
              <?php if ($c['prestacao_url']): ?><a class="ccia-apoio-secondary" href="<?php echo esc_url($c['prestacao_url']); ?>" target="_blank" rel="noopener noreferrer">Prestação de contas <span aria-hidden="true">↗</span></a><?php endif; ?>
            </div>
          </div>
        </div>
        <?php return (string) ob_get_clean();
    }

    public static function assets(): void {
        wp_enqueue_style('ccia-apoio', plugin_dir_url(__FILE__).'assets/apoio.css', [], self::VERSION);
        wp_enqueue_script('ccia-apoio', plugin_dir_url(__FILE__).'assets/apoio.js', [], self::VERSION, true);
        wp_localize_script('ccia-apoio', 'CCIA_APOIO', ['html' => self::shortcode()]);
    }
}
CCIA_Apoio::init();
