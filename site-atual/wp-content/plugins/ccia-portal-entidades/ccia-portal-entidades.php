<?php
/**
 * Plugin Name: CCIA — Portal de Entidades
 * Description: Portal público de entidades com gestão pelo CCIA, fotos, galerias e orientação para novas iniciativas.
 * Version: 1.1.0
 * Author: CCIA — UFSCar Sorocaba
 * Text Domain: ccia-entidades
 */
if (!defined('ABSPATH')) { exit; }

final class CCIA_Portal_Entidades {
    const TYPE = 'ccia_entidade';
    const TAX = 'ccia_tipo_entidade';
    const PAGE_OPT = 'ccia_entidades_page_id';
    const SEED_OPT = 'ccia_entidades_seed_v1';
    const VERSION_OPT = 'ccia_entidades_plugin_version';
    const MEDIA_OPT = 'ccia_entidades_media_not_v110';
    const META_PREFIX = '_ccia_en_';
    const FIELDS = array(
        'resumo' => 'text', 'fundacao' => 'text', 'duracao' => 'text',
        'email' => 'email', 'instagram' => 'url', 'linkedin' => 'url',
        'participacao' => 'textarea', 'logo_id' => 'integer', 'capa_id' => 'integer',
        'galeria_ids' => 'ids', 'destaque' => 'checkbox', 'fonte' => 'url',
    );

    public static function init() {
        add_action('init', array(__CLASS__, 'register'));
        add_action('init', array(__CLASS__, 'maybe_upgrade'), 20);
        add_action('admin_init', array(__CLASS__, 'import_notion_media'), 40);
        add_action('add_meta_boxes', array(__CLASS__, 'meta_boxes'));
        add_action('save_post_' . self::TYPE, array(__CLASS__, 'save_post'));
        add_action('admin_enqueue_scripts', array(__CLASS__, 'admin_assets'));
        add_action('wp_enqueue_scripts', array(__CLASS__, 'public_assets'));
        add_shortcode('ccia_portal_entidades', array(__CLASS__, 'shortcode'));
        add_filter('manage_' . self::TYPE . '_posts_columns', array(__CLASS__, 'columns'));
        add_action('manage_' . self::TYPE . '_posts_custom_column', array(__CLASS__, 'column'), 10, 2);
        add_filter('post_row_actions', array(__CLASS__, 'row_actions'), 10, 2);
        add_action('admin_post_ccia_en_toggle', array(__CLASS__, 'toggle'));
        add_action('admin_notices', array(__CLASS__, 'admin_notice'));
    }
    public static function register() {
        register_post_type(self::TYPE, array(
            'labels' => array(
                'name' => 'Entidades CCIA', 'singular_name' => 'Entidade',
                'add_new' => 'Adicionar entidade', 'add_new_item' => 'Adicionar entidade',
                'edit_item' => 'Editar entidade', 'new_item' => 'Nova entidade',
                'view_item' => 'Visualizar entidade', 'search_items' => 'Buscar entidades',
                'not_found' => 'Nenhuma entidade encontrada', 'menu_name' => 'Entidades CCIA',
                'all_items' => 'Todas as entidades',
            ),
            'public' => false,
            'publicly_queryable' => false,
            'show_ui' => true, 'show_in_menu' => true, 'show_in_rest' => true,
            'menu_icon' => 'dashicons-groups', 'menu_position' => 24,
            'supports' => array('title', 'editor', 'revisions', 'page-attributes'),
            'capability_type' => 'post', 'hierarchical' => false,
            'has_archive' => false,
        ));
        register_taxonomy(self::TAX, self::TYPE, array(
            'hierarchical' => true, 'show_ui' => true, 'show_admin_column' => true,
            'show_in_rest' => true, 'public' => false,
            'labels' => array('name' => 'Categorias de entidades', 'singular_name' => 'Categoria', 'menu_name' => 'Categorias'),
        ));
    }
    private static function meta($id, $key) {
        return get_post_meta($id, self::META_PREFIX . $key, true);
    }
    public static function activate() {
        self::register();
        self::create_page();
        if (!get_option(self::SEED_OPT)) { self::seed(); }
        self::maybe_upgrade();
        flush_rewrite_rules(false);
    }
    /** Atualizações incrementais: não redefine cadastros editados e não exclui mídias. */
    public static function maybe_upgrade() {
        if (version_compare((string) get_option(self::VERSION_OPT, '1.0.0'), '1.1.0', '>=')) { return; }
        // A remoção de DSWA vale somente para o registro inicial do Notion (não afeta outras entidades).
        $items = get_posts(array('post_type' => self::TYPE, 'post_status' => array('publish','draft','pending','private'),
            'posts_per_page' => 50, 'suppress_filters' => true));
        foreach ($items as $item) {
            if ($item->post_title === 'DSWA' &&
                strpos((string) self::meta($item->ID, 'fonte'), '30d2593e1044808d85c1eb5f5a2a319c') !== false) {
                wp_trash_post($item->ID); // Reversível na lixeira do WordPress.
            }
        }
        update_option(self::VERSION_OPT, '1.1.0', false);
    }
    private static function create_page() {
        $id = (int) get_option(self::PAGE_OPT);
        if ($id && get_post_status($id) && get_post_status($id) !== 'trash') { return $id; }
        $existing = get_page_by_path('portal-de-entidades');
        if ($existing instanceof WP_Post) {
            $id = $existing->ID;
            if (strpos((string) $existing->post_content, '[ccia_portal_entidades]') === false) {
                // Nunca sobrescreve uma página existente com conteúdo de outra funcionalidade.
                $id = 0;
            }
        }
        if (!$id) {
            $slug = $existing ? 'comunidade-entidades-ccia' : 'portal-de-entidades';
            $other = get_page_by_path($slug);
            if ($other && strpos((string) $other->post_content, '[ccia_portal_entidades]') !== false) {
                $id = $other->ID;
            } else {
                $id = wp_insert_post(array(
                    'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Portal de Entidades',
                    'post_name' => $slug, 'post_content' => '[ccia_portal_entidades]',
                    'comment_status' => 'closed',
                ));
            }
        }
        if ($id && !is_wp_error($id)) {
            update_option(self::PAGE_OPT, (int) $id);
            $templates = wp_get_theme()->get_page_templates(null, 'page');
            if (is_array($templates) && array_key_exists('page-teste-fluxograma.php', $templates)) {
                update_post_meta($id, '_wp_page_template', 'page-teste-fluxograma.php');
            }
        }
        return $id;
    }
    /** Fotos fornecidas na exportação Notion do próprio CCIA. URLs locais estáveis. */
    private static function media_map() {
        static $map = null;
        if ($map === null) { $map = require __DIR__ . '/media-map.php'; }
        return $map;
    }
    private static function media_fallback($id) {
        if (get_post_meta($id, '_ccia_en_import_complete', true)) { return null; }
        $slug = get_post_field('post_name', $id);
        $map = self::media_map();
        return isset($map[$slug]) ? $map[$slug] : null;
    }
    private static function media_asset($rel) {
        if (!$rel || strpos($rel, 'assets/notion-media/') !== 0 || strpos($rel, '..') !== false) { return ''; }
        return plugin_dir_url(__FILE__) . $rel;
    }
    /** Importação automática e idempotente; roda apenas no painel com permissão de gestão.
        Copia para wp-content/uploads para que imagens sobrevivam às próximas versões do plugin.
        Não sobrescreve logotipo, capa nem galeria já escolhidos por um administrador. */
    public static function import_notion_media() {
        if (!current_user_can('manage_options') || get_option(self::MEDIA_OPT)) { return; }
        $map = self::media_map();
        $all_ok = true;
        foreach ($map as $slug => $entry) {
            $posts = get_posts(array('post_type'=>self::TYPE, 'name'=>$slug,
                'post_status'=>array('publish','draft','pending','private'), 'posts_per_page'=>1));
            if (!$posts) { continue; } // entidades excluídas nunca serão recriadas
            $entity = $posts[0];
            if (get_post_meta($entity->ID, '_ccia_en_import_complete', true)) { continue; }
            $ids = array();
            foreach ($entry['files'] as $index=>$rel) {
                $local = plugin_dir_path(__FILE__) . $rel;
                if (!is_file($local)) { $all_ok = false; break; }
                $key = $slug . '/' . basename($rel);
                $attachments = get_posts(array('post_type'=>'attachment','post_status'=>'inherit',
                    'posts_per_page'=>1, 'meta_key'=>'_ccia_en_source_key', 'meta_value'=>$key));
                $attachment_id = $attachments ? (int)$attachments[0]->ID : 0;
                if (!$attachment_id) {
                    $raw = file_get_contents($local);
                    if ($raw === false) { $all_ok = false; break; }
                    $filename = 'ccia-entidade-' . $slug . '-' . basename($rel);
                    $upload = wp_upload_bits($filename, null, $raw);
                    unset($raw);
                    if (!empty($upload['error']) || empty($upload['file'])) { $all_ok = false; break; }
                    $size = getimagesize($local);
                    if (!$size) { $all_ok = false; break; }
                    $attachment_id = wp_insert_attachment(array(
                        'post_mime_type'=>'image/webp',
                        'post_title'=>sprintf('CCIA — %s — foto %02d (Notion)', $entity->post_title, $index + 1),
                        'post_status'=>'inherit',
                        'post_parent'=>$entity->ID,
                        'post_excerpt'=>'Imagem da exportação original do Portal de Entidades no Notion.'
                    ), $upload['file'], $entity->ID, true);
                    if (is_wp_error($attachment_id) || !$attachment_id) { $all_ok = false; break; }
                    update_post_meta($attachment_id, '_ccia_en_source_key', $key);
                    // Original otimizado já tem resolução adequada, não precisa gerar thumbnails pesados.
                    wp_update_attachment_metadata($attachment_id, array(
                        'width'=>$size[0], 'height'=>$size[1],
                        'file'=>_wp_relative_upload_path($upload['file']), 'sizes'=>array(), 'image_meta'=>array()
                    ));
                }
                $ids[] = $attachment_id;
            }
            if (count($ids) !== count($entry['files'])) { $all_ok = false; continue; }
            // Campos preenchidos pelo CCIA têm prioridade sobre as fotos de origem.
            if (!self::meta($entity->ID, 'logo_id') && $entry['logo'] >= 0) {
                update_post_meta($entity->ID, self::META_PREFIX . 'logo_id', (int)$ids[$entry['logo']]);
            }
            if (!self::meta($entity->ID, 'capa_id') && $entry['cover'] >= 0) {
                update_post_meta($entity->ID, self::META_PREFIX . 'capa_id', (int)$ids[$entry['cover']]);
            }
            if (!self::meta($entity->ID, 'galeria_ids')) {
                update_post_meta($entity->ID, self::META_PREFIX . 'galeria_ids', implode(',', $ids));
            }
            update_post_meta($entity->ID, '_ccia_en_import_complete', '1');
        }
        if ($all_ok) { update_option(self::MEDIA_OPT, 1, false); }
    }
    public static function meta_boxes() {
        add_meta_box('ccia_en_dados', 'Informações públicas e links', array(__CLASS__, 'meta_box'), self::TYPE, 'normal', 'high');
        add_meta_box('ccia_en_exibicao', 'Exibição no portal', array(__CLASS__, 'display_box'), self::TYPE, 'side', 'high');
    }
    public static function meta_box($post) {
        wp_nonce_field('ccia_en_save', 'ccia_en_nonce');
        $fields = array(
            'resumo' => array('Resumo do cartão', 'text', 'Uma frase curta para o catálogo.'),
            'fundacao' => array('Fundado em', 'text', 'Ex.: 2018'),
            'duracao' => array('Duração de participação', 'text', 'Ex.: 1 semestre'),
            'email' => array('E-mail público', 'email', ''),
            'instagram' => array('Instagram (URL completa)', 'url', 'https://www.instagram.com/...'),
            'linkedin' => array('LinkedIn (URL completa)', 'url', 'https://www.linkedin.com/...'),
            'participacao' => array('Como participar', 'textarea', 'Explique como participar da entidade e onde obter informações atualizadas.'),
            'fonte' => array('Fonte original no Notion', 'url', 'Apenas para referência interna.'),
        );
        echo '<p>O <strong>título</strong> é o nome da entidade. Use o editor de texto principal para a página individual: objetivos, projetos, benefícios, imagens e demais informações.</p>';
        foreach ($fields as $key => $cfg) {
            $id = 'ccia_en_' . $key;
            $val = self::meta($post->ID, $key);
            echo '<p><label for="' . esc_attr($id) . '"><strong>' . esc_html($cfg[0]) . '</strong></label><br>';
            if ($cfg[1] === 'textarea') {
                echo '<textarea id="' . esc_attr($id) . '" name="' . esc_attr($id) . '" rows="3" style="width:100%">' . esc_textarea($val) . '</textarea>';
            } else {
                echo '<input id="' . esc_attr($id) . '" name="' . esc_attr($id) . '" type="' . esc_attr($cfg[1]) . '" value="' . esc_attr($val) . '" placeholder="' . esc_attr($cfg[2]) . '" style="width:100%">';
            }
            if ($cfg[2]) { echo '<small style="color:#667085">' . esc_html($cfg[2]) . '</small>'; }
            echo '</p>';
        }
    }
    public static function display_box($post) {
        $logo_id = (int) self::meta($post->ID, 'logo_id');
        $img = $logo_id ? wp_get_attachment_image($logo_id, 'thumbnail', false, array('style' => 'width:95px;height:95px;object-fit:contain;border-radius:50%;border:1px solid #ddd;display:block;margin:8px 0;')) : '';
        echo '<p><strong>Logotipo oficial</strong></p>';
        echo '<div id="ccia-en-logo-preview">' . wp_kses_post($img) . '</div>';
        echo '<input type="hidden" id="ccia-en-logo-id" name="ccia_en_logo_id" value="' . esc_attr($logo_id) . '">';
        echo '<p><button type="button" class="button" id="ccia-en-logo-pick">Escolher na biblioteca de mídia</button> <button type="button" class="button-link-delete" id="ccia-en-logo-clear">Remover</button></p>';
        echo '<p style="color:#555">Sem logotipo, o portal exibe as iniciais da entidade — não cria símbolos fictícios.</p><hr>';
        $capa_id = (int) self::meta($post->ID, 'capa_id');
        $capa = $capa_id ? wp_get_attachment_image($capa_id, 'thumbnail', false, array('style' => 'width:130px;height:92px;object-fit:cover;border-radius:8px;display:block;margin:8px 0;')) : '';
        echo '<hr><p><strong>Foto da entidade</strong><br><small>Uma imagem real de atividade ou equipe. Na ausência de logo, ela aparece no círculo do catálogo.</small></p>';
        echo '<div id="ccia-en-capa-preview">' . wp_kses_post($capa) . '</div>';
        echo '<input type="hidden" id="ccia-en-capa-id" name="ccia_en_capa_id" value="' . esc_attr($capa_id) . '">';
        echo '<p><button type="button" class="button" id="ccia-en-capa-pick">Escolher foto</button> <button type="button" class="button-link-delete" id="ccia-en-capa-clear">Remover</button></p>';
        $gallery_ids = trim((string) self::meta($post->ID, 'galeria_ids'));
        $gallery_html = '';
        foreach (array_filter(array_map('absint', explode(',', $gallery_ids))) as $img_id) {
            $gallery_html .= wp_get_attachment_image($img_id, 'thumbnail', false, array('style' => 'width:65px;height:65px;object-fit:cover;border-radius:6px;'));
        }
        echo '<hr><p><strong>Galeria de fotos</strong><br><small>Selecione várias imagens existentes na Biblioteca de mídia. Elas aparecem dentro da página da entidade.</small></p>';
        echo '<div id="ccia-en-galeria-preview" style="display:flex;flex-wrap:wrap;gap:6px;">' . wp_kses_post($gallery_html) . '</div>';
        echo '<input type="hidden" id="ccia-en-galeria-ids" name="ccia_en_galeria_ids" value="' . esc_attr($gallery_ids) . '">';
        echo '<p><button type="button" class="button" id="ccia-en-galeria-pick">Selecionar fotos</button> <button type="button" class="button-link-delete" id="ccia-en-galeria-clear">Limpar galeria</button></p>';
        echo '<p><label><input type="checkbox" name="ccia_en_destaque" value="1" ' . checked((bool) self::meta($post->ID, 'destaque'), true, false) . '> Destacar no início do catálogo</label></p>';
        echo '<p>Em <strong>Publicar</strong>, use <strong>Rascunho</strong> para ocultar uma entidade temporariamente. Para removê-la, use <strong>Mover para a lixeira</strong>.</p>';
        echo '<p>Em <strong>Atributos da página → Ordem</strong>, use 0, 1, 2… para definir a posição.</p>';
    }
    public static function save_post($id) {
        if (!isset($_POST['ccia_en_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['ccia_en_nonce'])), 'ccia_en_save')) { return; }
        if ((defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) || wp_is_post_revision($id) || !current_user_can('edit_post', $id)) { return; }
        foreach (self::FIELDS as $field => $type) {
            $name = 'ccia_en_' . $field;
            $raw = isset($_POST[$name]) ? wp_unslash($_POST[$name]) : '';
            if ($type === 'checkbox') { $value = ($raw === '1') ? '1' : ''; }
            elseif ($type === 'integer') { $value = absint($raw); if ($value && !wp_attachment_is_image($value)) { $value = 0; } }
            elseif ($type === 'ids') {
                $ids = array_unique(array_filter(array_map('absint', preg_split('/[,\s]+/', (string) $raw))));
                $ids = array_filter($ids, 'wp_attachment_is_image');
                $value = implode(',', $ids);
            }
            elseif ($type === 'url') { $value = esc_url_raw($raw, array('http', 'https')); }
            elseif ($type === 'email') { $value = sanitize_email($raw); }
            elseif ($type === 'textarea') { $value = sanitize_textarea_field($raw); }
            else { $value = sanitize_text_field($raw); }
            update_post_meta($id, self::META_PREFIX . $field, $value);
        }
    }
    public static function admin_assets($hook) {
        $screen = get_current_screen();
        if (!$screen || $screen->post_type !== self::TYPE || !in_array($screen->base, array('post', 'post-new'), true)) { return; }
        wp_enqueue_media();
        wp_enqueue_script('ccia-en-admin', plugin_dir_url(__FILE__) . 'assets/admin.js', array('jquery'), '1.1.0', true);
    }
    public static function public_assets() {
        global $post;
        if (!($post instanceof WP_Post) || !has_shortcode((string) $post->post_content, 'ccia_portal_entidades')) { return; }
        wp_enqueue_style('ccia-portal-entidades', plugin_dir_url(__FILE__) . 'assets/portal.css', array(), '1.1.0');
        wp_enqueue_script('ccia-portal-entidades', plugin_dir_url(__FILE__) . 'assets/portal.js', array(), '1.1.0', true);
    }
    public static function columns($cols) {
        return array('cb' => $cols['cb'], 'title' => 'Entidade', 'ccia_cat' => 'Categoria', 'ccia_state' => 'Visibilidade', 'ccia_order' => 'Ordem', 'date' => 'Atualização');
    }
    public static function column($col, $id) {
        if ($col === 'ccia_cat') { $terms = get_the_terms($id, self::TAX); echo $terms && !is_wp_error($terms) ? esc_html(implode(', ', wp_list_pluck($terms, 'name'))) : '—'; }
        if ($col === 'ccia_state') { echo get_post_status($id) === 'publish' ? '🟢 Publicada' : '⚪ Oculta / rascunho'; }
        if ($col === 'ccia_order') { echo esc_html((string) get_post_field('menu_order', $id)); }
    }
    public static function row_actions($actions, $post) {
        if ($post->post_type !== self::TYPE || !current_user_can('edit_post', $post->ID)) { return $actions; }
        $status = $post->post_status;
        if (!in_array($status, array('publish', 'draft'), true)) { return $actions; }
        $to = $status === 'publish' ? 'draft' : 'publish';
        $label = $to === 'draft' ? 'Ocultar do portal' : 'Publicar no portal';
        $url = wp_nonce_url(add_query_arg(array('action' => 'ccia_en_toggle', 'entity_id' => $post->ID, 'status' => $to), admin_url('admin-post.php')), 'ccia_en_toggle_' . $post->ID);
        $actions['ccia_en_toggle'] = '<a href="' . esc_url($url) . '">' . esc_html($label) . '</a>';
        $actions['ccia_en_public'] = '<a href="' . esc_url(self::entity_url($post)) . '" target="_blank" rel="noopener">Página pública</a>';
        return $actions;
    }
    public static function toggle() {
        $id = isset($_GET['entity_id']) ? absint($_GET['entity_id']) : 0;
        $target = isset($_GET['status']) ? sanitize_key(wp_unslash($_GET['status'])) : '';
        if (!$id || get_post_type($id) !== self::TYPE || !current_user_can('edit_post', $id) || !in_array($target, array('draft', 'publish'), true)) { wp_die('Ação não permitida.', '', array('response' => 403)); }
        check_admin_referer('ccia_en_toggle_' . $id);
        wp_update_post(array('ID' => $id, 'post_status' => $target));
        wp_safe_redirect(add_query_arg(array('post_type' => self::TYPE, 'ccia_en_notice' => $target), admin_url('edit.php')));
        exit;
    }
    public static function admin_notice() {
        if (!isset($_GET['ccia_en_notice'])) { return; }
        $screen = get_current_screen();
        if (!$screen || $screen->post_type !== self::TYPE) { return; }
        $notice = sanitize_key(wp_unslash($_GET['ccia_en_notice']));
        if (!in_array($notice, array('draft', 'publish'), true)) { return; }
        echo '<div class="notice notice-success is-dismissible"><p>' . esc_html($notice === 'draft' ? 'Entidade oculta do portal, mas preservada no WordPress.' : 'Entidade publicada no portal.') . '</p></div>';
    }
    public static function page_url() {
        $manual = get_page_by_path('portal-de-entidades');
        if ($manual instanceof WP_Post && $manual->post_status === 'publish' && has_shortcode((string)$manual->post_content, 'ccia_portal_entidades')) {
            return get_permalink($manual->ID);
        }
        $id = (int) get_option(self::PAGE_OPT);
        return $id && get_post_status($id) && get_post_status($id) !== 'trash' ? get_permalink($id) : home_url('/portal-de-entidades/');
    }
    public static function entity_url($post) {
        return add_query_arg('ccia_entidade', $post->post_name, self::page_url());
    }
    private static function logo($id, $name, $class = '') {
        $logo_id = (int) self::meta($id, 'logo_id');
        if ($logo_id && wp_attachment_is_image($logo_id)) {
            return '<span class="ccia-en-logo ' . esc_attr($class) . '">' . wp_get_attachment_image($logo_id, 'medium', false, array('loading' => 'lazy', 'alt' => 'Logotipo de ' . $name)) . '</span>';
        }
        $capa_id = (int) self::meta($id, 'capa_id');
        if ($capa_id && wp_attachment_is_image($capa_id)) {
            return '<span class="ccia-en-logo ccia-en-photo ' . esc_attr($class) . '">' . wp_get_attachment_image($capa_id, 'medium', false, array('loading' => 'lazy', 'alt' => 'Foto de ' . $name)) . '</span>';
        }
        $fallback = self::media_fallback($id);
        if ($fallback) {
            $photo = $fallback['logo'] >= 0 ? $fallback['logo'] : $fallback['cover'];
            if ($photo >= 0 && isset($fallback['files'][$photo])) {
                $src = self::media_asset($fallback['files'][$photo]);
                $cls = $fallback['logo'] < 0 ? ' ccia-en-photo' : '';
                return '<span class="ccia-en-logo ' . esc_attr($class) . $cls . '"><img src="' . esc_url($src) . '" loading="lazy" alt="' . esc_attr($fallback['logo'] < 0 ? 'Foto da entidade ' . $name : 'Logotipo de ' . $name) . '"></span>';
            }
        }
        $words = preg_split('/\s+/u', trim($name));
        $short = (function_exists('mb_substr') ? mb_substr($words[0], 0, 2) : substr($words[0], 0, 2));
        return '<span class="ccia-en-logo ccia-en-monogram ' . esc_attr($class) . '" aria-label="Logo não cadastrado; iniciais de ' . esc_attr($name) . '">' . esc_html(function_exists('mb_strtoupper') ? mb_strtoupper($short) : strtoupper($short)) . '</span>';
    }
    private static function ic($name) {
        $paths = array(
            'arrow'=>'<path d="M4 12h16m-6-6 6 6-6 6"/>',
            'back'=>'<path d="M20 12H4m6-6-6 6 6 6"/>',
            'search'=>'<circle cx="10.5" cy="10.5" r="7"/><path d="m16 16 5 5"/>',
            'people'=>'<circle cx="8" cy="8" r="3"/><circle cx="17" cy="9" r="2.5"/><path d="M2 21v-2a6 6 0 0 1 12 0v2m2-7a5 5 0 0 1 6 5v2"/>',
            'calendar'=>'<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 2v6m10-6v6M3 10h18"/>',
            'book'=>'<path d="M12 6c-3-2-7-2-10-1v14c3-1 7-1 10 1 3-2 7-2 10-1V5c-3-1-7-1-10 1zm0 0v14"/>',
            'rocket'=>'<path d="M4 17c-1-7 4-12 14-13 1 10-5 15-13 14m7-9 3 3M3 21l5-2-3-3-2 5z"/>',
            'star'=>'<path d="m12 2 3.5 6.5L22 12l-6.5 3.5L12 22l-3.5-6.5L2 12l6.5-3.5z"/>',
            'pin'=>'<path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0z"/><circle cx="12" cy="10" r="2"/>',
            'create'=>'<path d="M12 20h9M3 17.5V21h3.5L19.7 7.8a2.5 2.5 0 0 0-3.5-3.5L3 17.5z"/><path d="m14.4 6.1 3.5 3.5"/>',
            'mail'=>'<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m2 6 10 8L22 6"/>',
            'external'=>'<path d="M14 3h7v7m0-7L10 14M20 14v6H4V4h6"/>',
        );
        return '<svg class="ccia-en-ic" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($paths[$name] ?? $paths['star']) . '</svg>';
    }
    private static function entries() {
        return get_posts(array('post_type' => self::TYPE, 'post_status' => 'publish', 'posts_per_page' => 150,
            'orderby' => array('menu_order' => 'ASC', 'title' => 'ASC'), 'order' => 'ASC', 'suppress_filters' => false));
    }
    public static function shortcode($atts = array()) {
        $entidade = isset($_GET['ccia_entidade']) && is_string($_GET['ccia_entidade']) ? sanitize_title(wp_unslash($_GET['ccia_entidade'])) : '';
        if ($entidade) {
            $posts = get_posts(array('post_type' => self::TYPE, 'name' => $entidade, 'post_status' => 'publish', 'posts_per_page' => 1));
            return $posts ? self::detail($posts[0]) : '<div class="ccia-en"><div class="ccia-en-wrap"><a class="ccia-en-back" href="' . esc_url(self::page_url()) . '">← Voltar às entidades</a><h2>Entidade indisponível</h2><p>Esta entidade foi retirada do portal ou não existe mais.</p></div></div>';
        }
        $entries = self::entries();
        $categories = get_terms(array('taxonomy' => self::TAX, 'hide_empty' => true));
        if (is_wp_error($categories)) { $categories = array(); }
        ob_start(); ?>
        <div class="ccia-en" data-ccia-portal="1">
          <header class="ccia-en-hero">
            <div class="ccia-en-wrap ccia-en-hero-content">
                <div class="ccia-en-crumb">CCIA <span>/</span> Comunidade <span>/</span> Entidades</div>
                <h1>Portal de Entidades<span class="ccia-en-dot">.</span></h1>
                <p>O ecossistema estudantil da Computação e IA em um só lugar. Descubra projetos, conheça pessoas e participe da vida universitária.</p>
            </div>
            <div class="ccia-en-hero-art" aria-hidden="true"><span></span><span></span><span></span></div>
          </header>
          <div class="ccia-en-wrap ccia-en-body">
            <nav class="ccia-en-tabs" aria-label="Seções do portal">
                <button class="is-current" type="button" data-ccia-tab="catalogo" aria-pressed="true"><?php echo self::ic('people'); ?> Entidades</button>
                <button type="button" data-ccia-tab="guia" aria-pressed="false"><?php echo self::ic('book'); ?> Guia de participação</button>
                <button type="button" data-ccia-tab="construir" aria-pressed="false"><?php echo self::ic('create'); ?> Construa uma entidade</button>
            </nav>
            <div class="ccia-en-panel" id="ccia-en-panel-catalogo" data-ccia-panel="catalogo">
                <div class="ccia-en-main-grid">
                    <main class="ccia-en-center">
                        <div class="ccia-en-listhead">
                            <div><h2>Entidades da Computação e IA<span class="ccia-en-dot">.</span></h2><p>Explore as organizações e encontre uma que combina com você.</p></div>
                            <div class="ccia-en-controls">
                                <label class="ccia-en-search"><?php echo self::ic('search'); ?><span class="screen-reader-text">Buscar entidades</span><input type="search" id="ccia-en-query" placeholder="Buscar entidade..." autocomplete="off" aria-label="Buscar entidade"></label>
                                <label class="ccia-en-filter"><span class="screen-reader-text">Filtrar por categoria</span><select id="ccia-en-filter"><option value="">Todas as categorias</option><?php foreach ($categories as $cat): ?><option value="<?php echo esc_attr((string) $cat->term_id); ?>"><?php echo esc_html($cat->name); ?></option><?php endforeach; ?></select></label>
                            </div>
                        </div>
                        <div class="ccia-en-cards" id="ccia-en-cards">
                            <?php foreach ($entries as $post):
                                $terms = get_the_terms($post->ID, self::TAX);
                                $term = $terms && !is_wp_error($terms) ? $terms[0] : null;
                                $allcat = $terms && !is_wp_error($terms) ? implode(' ', wp_list_pluck($terms, 'term_id')) : '';
                                $res = self::meta($post->ID, 'resumo');
                                $featured = self::meta($post->ID, 'destaque');
                                $search = $post->post_title . ' ' . $res . ' ' . ($term ? $term->name : '');
                            ?>
                            <a class="ccia-en-card <?php echo $featured ? 'ccia-en-featured' : ''; ?>" href="<?php echo esc_url(self::entity_url($post)); ?>" data-search="<?php echo esc_attr($search); ?>" data-cats="<?php echo esc_attr(' ' . $allcat . ' '); ?>">
                                <?php echo self::logo($post->ID, $post->post_title); ?>
                                <span class="ccia-en-cardbody"><strong><?php echo esc_html($post->post_title); ?></strong><small><?php echo esc_html($res); ?></small><span class="ccia-en-tag"><?php echo esc_html($term ? $term->name : 'Entidade'); ?></span></span>
                                <span class="ccia-en-cardgo" aria-hidden="true"><?php echo self::ic('arrow'); ?></span>
                            </a>
                            <?php endforeach; ?>
                        </div>
                        <div id="ccia-en-noresult" class="ccia-en-empty" hidden>Nenhuma entidade corresponde à busca. Tente outro termo ou categoria.</div>
                        <?php if (!$entries): ?><p class="ccia-en-empty">Nenhuma entidade publicada ainda. O CCIA pode cadastrar uma pelo painel do WordPress.</p><?php endif; ?>
                    </main>
                    <aside class="ccia-en-aside">
                        <button type="button" data-ccia-tab="guia" class="ccia-en-promo"><span class="ccia-en-promoicon"><?php echo self::ic('people'); ?></span><strong>Quer participar?</strong><small>Descubra os benefícios e saiba como entrar em uma entidade.</small><span>Guia de participação <?php echo self::ic('arrow'); ?></span></button>
                        <button type="button" data-ccia-tab="construir" class="ccia-en-promo"><span class="ccia-en-promoicon"><?php echo self::ic('create'); ?></span><strong>Construa uma entidade</strong><small>Tem uma ideia? Conheça as possibilidades de orientação oferecidas pelo CCIA.</small><span>Enviar uma proposta <?php echo self::ic('arrow'); ?></span></button>
                    </aside>
                </div>
                <button class="ccia-en-construction-strip" data-ccia-tab="construir" type="button"><span><?php echo self::ic('create'); ?></span><span><strong>Construa uma entidade</strong><small>Ideias para projetos do CCIA ou iniciativas estudantis independentes.</small></span><span class="ccia-en-strip-link">Saiba como <?php echo self::ic('arrow'); ?></span></button>
            </div>
            <section class="ccia-en-panel" id="ccia-en-panel-guia" data-ccia-panel="guia" hidden>
                <div class="ccia-en-sectionlead"><span class="ccia-en-kicker">PARTICIPE</span><h2>Guia de participação<span class="ccia-en-dot">.</span></h2><p>As entidades oferecem experiências de colaboração, aprendizado e pertencimento fora da sala de aula.</p></div>
                <div class="ccia-en-guidegrid"><article><span><?php echo self::ic('star'); ?></span><h3>Por que participar?</h3><p>Crescimento pessoal, networking, experiência em projetos, habilidades de organização e oportunidades acadêmicas.</p></article><article><span><?php echo self::ic('people'); ?></span><h3>Posso participar de mais de uma?</h3><p>Depende das regras e da disponibilidade de cada entidade. Muitas aceitam participantes em mais de uma atividade.</p></article><article><span><?php echo self::ic('create'); ?></span><h3>Tenho uma ideia, e agora?</h3><p>Na aba <strong>Construa uma entidade</strong>, você pode apresentar sua proposta para avaliação ou pedir orientação para organizar seu grupo.</p></article></div>
                <div class="ccia-en-note"><strong>Você não precisa começar sabendo tudo.</strong><p>Muitas atividades existem justamente para proporcionar experiência. Consulte as condições de cada entidade — algumas podem exigir conhecimentos específicos.</p></div>
            </section>
            <section class="ccia-en-panel" id="ccia-en-panel-construir" data-ccia-panel="construir" hidden>
                <div class="ccia-en-sectionlead"><span class="ccia-en-kicker">SUA IDEIA IMPORTA</span><h2>Construa uma entidade<span class="ccia-en-dot">.</span></h2><p>Quer propor um novo projeto para o CCIA considerar ou criar uma entidade independente? Apresente a sua ideia. O Centro Acadêmico pode orientar e indicar caminhos — a criação e a execução da entidade são responsabilidade de quem a propõe.</p></div>
                <div class="ccia-en-build-grid">
                    <div class="ccia-en-build-copy"><h3>Qual é o próximo passo?</h3><p>Escolha o tipo de proposta e descreva o que você imagina. Vamos abrir um rascunho de e-mail para que você revise e envie à equipe.</p><div class="ccia-en-note"><strong>O CCIA ajuda, mas não cria a entidade por você.</strong><p>A orientação não representa aprovação, financiamento, institucionalização ou compromisso de executar a proposta. Projetos sugeridos ao CCIA também dependem da análise e da disponibilidade da equipe.</p></div><p class="ccia-en-build-email">Contato: <a href="mailto:contato.ufsccia@gmail.com">contato.ufsccia@gmail.com</a></p></div>
                    <form class="ccia-en-proposal" data-ccia-proposta>
                        <label for="ccia-en-proposta-tipo">O que você quer propor?</label>
                        <select id="ccia-en-proposta-tipo" name="tipo" required><option value="entidade">Criar uma entidade independente (quero orientação)</option><option value="projeto">Sugerir um projeto para o CCIA avaliar</option></select>
                        <label for="ccia-en-proposta-nome">Seu nome ou como prefere ser chamado</label>
                        <input id="ccia-en-proposta-nome" name="nome" maxlength="120" required placeholder="Seu nome">
                        <label for="ccia-en-proposta-titulo">Nome ou tema da ideia</label>
                        <input id="ccia-en-proposta-titulo" name="titulo" maxlength="150" required placeholder="Ex.: Grupo de estudos em robótica">
                        <label for="ccia-en-proposta-descricao">Conte mais sobre a sua proposta</label>
                        <textarea id="ccia-en-proposta-descricao" name="descricao" maxlength="3000" required rows="6" placeholder="Qual é a ideia, quem pode participar e como ela poderia funcionar?"></textarea>
                        <button type="submit" class="ccia-en-cta">Preparar e-mail para o CCIA <?php echo self::ic('arrow'); ?></button>
                        <small>Este botão apenas abre seu aplicativo de e-mail. Revise a mensagem e clique em Enviar no aplicativo para concluir.</small>
                    </form>
                </div>
            </section>
            <footer class="ccia-en-footer">CCIA · Universidade Federal de São Carlos — Campus Sorocaba <span>Conteúdo das entidades importado do Notion; informações institucionais sujeitas a atualização.</span></footer>
          </div>
        </div>
        <?php return ob_get_clean();
    }
    private static function detail($post) {
        $id = $post->ID; $title = get_the_title($id); $terms = get_the_terms($id, self::TAX);
        $category = ($terms && !is_wp_error($terms)) ? $terms[0]->name : 'Comunidade';
        $links = array('instagram' => 'Instagram', 'linkedin' => 'LinkedIn');
        ob_start(); ?>
        <article class="ccia-en ccia-en-detail">
          <div class="ccia-en-wrap">
            <a class="ccia-en-back" href="<?php echo esc_url(self::page_url()); ?>"><?php echo self::ic('back'); ?> Voltar ao Portal de Entidades</a>
            <div class="ccia-en-detail-hero">
                <?php echo self::logo($id, $title, 'ccia-en-detail-logo'); ?>
                <div><span class="ccia-en-kicker">CCIA / COMUNIDADE / <?php echo esc_html($category); ?></span><h1><?php echo esc_html($title); ?><span class="ccia-en-dot">.</span></h1><p><?php echo esc_html(self::meta($id, 'resumo')); ?></p></div>
            </div>
            <?php $cover_id = (int) self::meta($id, 'capa_id'); $fallback = self::media_fallback($id);
                  $cover_fallback = !$cover_id && $fallback && $fallback['cover'] >= 0 && isset($fallback['files'][$fallback['cover']]);
                  if (($cover_id && wp_attachment_is_image($cover_id)) || $cover_fallback): ?>
            <figure class="ccia-en-cover"><?php
                if ($cover_id && wp_attachment_is_image($cover_id)) {
                    echo wp_get_attachment_image($cover_id, 'large', false, array('loading' => 'lazy', 'alt' => 'Foto de ' . $title));
                } elseif ($cover_fallback) {
                    echo '<img src="' . esc_url(self::media_asset($fallback['files'][$fallback['cover']])) . '" loading="lazy" alt="Foto de ' . esc_attr($title) . '">';
                }
            ?></figure>
            <?php endif; ?>
            <div class="ccia-en-detail-grid">
                <main class="ccia-en-detail-copy">
                    <div class="ccia-en-article-content"><?php echo apply_filters('the_content', $post->post_content); ?></div>
                    <?php $gallery_ids = array_filter(array_map('absint', explode(',', (string) self::meta($id, 'galeria_ids'))));
                    if ($gallery_ids || $fallback): ?><section class="ccia-en-gallery"><h2>Galeria</h2><div class="ccia-en-gallery-grid">
                    <?php foreach ($gallery_ids as $img_id): if (!wp_attachment_is_image($img_id)) { continue; }
                        $full = wp_get_attachment_image_url($img_id, 'full'); if (!$full) {continue;} ?>
                        <a href="<?php echo esc_url($full); ?>" target="_blank" rel="noopener noreferrer" title="Abrir imagem em nova aba"><?php echo wp_get_attachment_image($img_id, 'medium_large', false, array('loading' => 'lazy', 'alt' => 'Atividade da entidade ' . $title)); ?></a>
                    <?php endforeach;
                        if (!$gallery_ids && $fallback): foreach ($fallback['files'] as $rel): $url=self::media_asset($rel); ?>
                        <a href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener noreferrer" title="Abrir imagem em nova aba"><img loading="lazy" alt="Imagem do Notion — <?php echo esc_attr($title); ?>" src="<?php echo esc_url($url); ?>"></a>
                    <?php endforeach; endif; ?></div></section><?php endif; ?>
                    <?php if (self::meta($id, 'participacao')): ?><section class="ccia-en-how"><h2>Como participar</h2><p><?php echo nl2br(esc_html(self::meta($id, 'participacao'))); ?></p></section><?php endif; ?>
                </main>
                <aside class="ccia-en-detail-aside"><h2>Informações</h2>
                    <?php $info = array('fundacao' => 'Fundação', 'duracao' => 'Duração de participação'); foreach ($info as $key => $label): $value = self::meta($id, $key); if ($value): ?><div class="ccia-en-datum"><span><?php echo esc_html($label); ?></span><strong><?php echo esc_html($value); ?></strong></div><?php endif; endforeach; ?>
                    <?php $email = self::meta($id, 'email'); if ($email): ?><a class="ccia-en-external" href="mailto:<?php echo esc_attr($email); ?>"><?php echo self::ic('mail'); ?> <?php echo esc_html($email); ?></a><?php endif; ?>
                    <?php foreach ($links as $key => $label): $url = self::meta($id, $key); if ($url): ?><a class="ccia-en-external" href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener noreferrer"><?php echo self::ic('external'); ?> <?php echo esc_html($label); ?></a><?php endif; endforeach; ?>
                    <p class="ccia-en-outdated">Informações originadas do Notion. Confirme contatos e requisitos atuais diretamente com a entidade.</p>
                </aside>
            </div>
            <footer class="ccia-en-footer"><a href="<?php echo esc_url(self::page_url()); ?>"><?php echo self::ic('back'); ?> Todas as entidades</a><span>CCIA · UFSCar Sorocaba</span></footer>
          </div>
        </article>
        <?php return ob_get_clean();
    }
    private static function seed() {
        require __DIR__ . '/seed.php';
        $rows = ccia_entidades_seed_rows();
        $terms = array_unique(array_column($rows, 'categoria'));
        foreach ($terms as $name) { if (!term_exists($name, self::TAX)) { wp_insert_term($name, self::TAX); } }
        foreach ($rows as $i => $item) {
            $existing = get_posts(array('post_type' => self::TYPE, 'post_status' => 'any', 'name' => sanitize_title($item['nome']), 'posts_per_page' => 1));
            if ($existing) { continue; }
            $id = wp_insert_post(array('post_type' => self::TYPE, 'post_status' => 'publish', 'post_title' => $item['nome'],
                'post_content' => $item['conteudo'], 'post_excerpt' => $item['resumo'], 'menu_order' => $i), true);
            if (is_wp_error($id)) { continue; }
            wp_set_object_terms($id, $item['categoria'], self::TAX);
            foreach (self::FIELDS as $field => $type) {
                if (isset($item[$field])) { update_post_meta($id, self::META_PREFIX . $field, $item[$field]); }
            }
        }
        update_option(self::SEED_OPT, 1, false);
    }
}
CCIA_Portal_Entidades::init();
register_activation_hook(__FILE__, array('CCIA_Portal_Entidades', 'activate'));
