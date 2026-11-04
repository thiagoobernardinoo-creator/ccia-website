<?php
if (!defined('ABSPATH')) { exit; }
/** Cada conteúdo recebe campos simples e previsíveis. */
function ccia_meta_definitions(): array {
    return [
        'ccia_evento' => [
            '_ccia_start' => ['Data e horário de início', 'datetime-local'],
            '_ccia_place' => ['Local', 'text'],
            '_ccia_url' => ['Link de inscrição / informações', 'url'],
        ],
        'ccia_oportunidade' => [
            '_ccia_organization' => ['Empresa / laboratório / organização', 'text'],
            '_ccia_place' => ['Local ou modalidade', 'text'],
            '_ccia_deadline' => ['Prazo de inscrição', 'date'],
            '_ccia_url' => ['Link do edital / candidatura', 'url'],
            '_ccia_status' => ['Situação (aberto, informativo, encerrado)', 'text'],
        ],
        'ccia_material' => [
            '_ccia_subject' => ['Disciplina e código', 'text'],
            '_ccia_year' => ['Ano / semestre', 'text'],
            '_ccia_url' => ['Link do arquivo / recurso', 'url'],
            '_ccia_source' => ['Origem e autorização de publicação', 'text'],
        ],
    ];
}
function ccia_register_fields(): void {
    foreach (ccia_meta_definitions() as $post_type => $fields) {
        foreach ($fields as $key => $def) {
            register_post_meta($post_type, $key, [
                'single' => true, 'type' => 'string', 'show_in_rest' => true,
                'sanitize_callback' => $def[1] === 'url' ? 'esc_url_raw' : 'sanitize_text_field',
                'auth_callback' => static function ($allowed, $meta_key, $post_id) { return current_user_can('edit_post', $post_id); },
            ]);
        }
    }
}
add_action('init', 'ccia_register_fields', 20);

function ccia_add_meta_boxes(): void {
    foreach (ccia_meta_definitions() as $type => $_) {
        add_meta_box('ccia_details', 'Dados para o portal CCIA', 'ccia_render_meta_box', $type, 'normal', 'high');
    }
}
add_action('add_meta_boxes', 'ccia_add_meta_boxes');
function ccia_render_meta_box(WP_Post $post): void {
    wp_nonce_field('ccia_save_meta', 'ccia_meta_nonce');
    $fields = ccia_meta_definitions()[$post->post_type] ?? [];
    echo '<p>Complete os dados antes de publicar. Publicações sem data de evento não aparecem na agenda.</p>';
    foreach ($fields as $key => $definition) {
        $value = (string) get_post_meta($post->ID, $key, true);
        echo '<p><label for="' . esc_attr($key) . '"><strong>' . esc_html($definition[0]) . '</strong></label><br>';
        echo '<input style="width:100%;max-width:620px" id="' . esc_attr($key) . '" name="ccia_meta[' . esc_attr($key) . ']" type="' . esc_attr($definition[1]) . '" value="' . esc_attr($value) . '"></p>';
    }
    if ($post->post_type === 'ccia_material') {
        echo '<p><strong>Atenção:</strong> verifique a permissão de compartilhamento antes de divulgar provas, slides ou materiais de terceiros.</p>';
    }
}
function ccia_save_meta(int $post_id): void {
    if (!isset($_POST['ccia_meta_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['ccia_meta_nonce'])), 'ccia_save_meta')) { return; }
    if ((defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) || wp_is_post_revision($post_id) || !current_user_can('edit_post', $post_id)) { return; }
    $type = get_post_type($post_id);
    $definitions = ccia_meta_definitions()[$type] ?? [];
    if (!$definitions) { return; }
    $incoming = isset($_POST['ccia_meta']) && is_array($_POST['ccia_meta']) ? wp_unslash($_POST['ccia_meta']) : [];
    foreach ($definitions as $key => $definition) {
        if (!array_key_exists($key, $incoming) || !is_scalar($incoming[$key])) { continue; }
        $value = (string) $incoming[$key];
        if ($definition[1] === 'datetime-local' && $value !== '' && !preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d$/', $value)) { continue; }
        if ($definition[1] === 'date' && $value !== '' && !preg_match('/^\d{4}-\d\d-\d\d$/', $value)) { continue; }
        $clean = $definition[1] === 'url' ? esc_url_raw($value) : sanitize_text_field($value);
        if ($clean === '') { delete_post_meta($post_id, $key); }
        else { update_post_meta($post_id, $key, $clean); }
    }
}
add_action('save_post', 'ccia_save_meta');
