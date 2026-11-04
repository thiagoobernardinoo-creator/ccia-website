<?php
if (!defined('ABSPATH')) { exit; }
/** Preparação do tema — sem registrar conteúdo acadêmico (responsabilidade do plugin). */
add_action('after_setup_theme', static function (): void {
    add_theme_support('title-tag');
    add_theme_support('post-thumbnails');
    add_theme_support('html5', ['search-form', 'gallery', 'caption', 'style', 'script']);
    add_theme_support('responsive-embeds');
    add_theme_support('editor-styles');
});
/** Os dados são carregados no HTML via WordPress, não por conteúdo ilustrativo fixo. */
function ccia_theme_public_data(): array {
    $feed = function_exists('ccia_public_feed') ? ccia_public_feed() : [
        'news' => [], 'events' => [], 'opportunities' => [], 'materialFiles' => [],
        'links' => ['avaliacoes' => '', 'entidades' => '', 'gradeCC' => 'https://www.dcomp.ufscar.br/matriz-curricular/', 'dcomp' => 'https://www.dcomp.ufscar.br/'],
        'graphs' => ['CC' => [], 'CDIA' => []],
    ];
    // O Portal de Entidades já é uma página interna, não o antigo endereço do Notion.
    if (!isset($feed['links']) || !is_array($feed['links'])) { $feed['links'] = []; }
    $feed['links']['entidades'] = esc_url_raw(home_url('/portal-de-entidades/'));
    $feed['quick'] = [
        ['icon' => 'file', 'title' => 'Banco de provas', 'href' => '#/academico#materiais'],
        ['icon' => 'calculator', 'title' => 'Calculadora de médias', 'href' => '#/academico#ferramentas'],
        ['icon' => 'graduation', 'title' => 'Guia para calouros', 'href' => '#/academico#guia'],
        ['icon' => 'flask', 'title' => 'Fluxograma interativo', 'href' => '#/academico#fluxograma'],
        ['icon' => 'users', 'title' => 'Portal de entidades', 'href' => esc_url_raw(home_url('/portal-de-entidades/'))],
        ['icon' => 'briefcase', 'title' => 'Estágios e oportunidades', 'href' => '#/oportunidades'],
        ['icon' => 'document', 'title' => 'Documentos', 'href' => '#/ccia#transparencia'],
        ['icon' => 'help', 'title' => 'Dúvidas frequentes', 'href' => '#/academico#faq'],
    ];
    $feed['materials'] = [
        ['title' => 'Banco de provas', 'desc' => 'Arquivos de avaliações de semestres anteriores.', 'icon' => 'file'],
        ['title' => 'Resumos e roteiros', 'desc' => 'Materiais compartilhados pela comunidade.', 'icon' => 'document'],
        ['title' => 'Slides e anotações', 'desc' => 'Materiais autorizados para divulgação.', 'icon' => 'book'],
        ['title' => 'Modelos e documentos', 'desc' => 'Documentos acadêmicos e institucionais.', 'icon' => 'folder'],
    ];
    return $feed;
}
add_action('wp_enqueue_scripts', static function (): void {
    $base = get_template_directory_uri();
    wp_enqueue_style('ccia-style', $base . '/assets/styles.css', [], '0.2.0');
    wp_enqueue_style('ccia-fonts', 'https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Fraunces:opsz,wght@9..144,600;9..144,700;9..144,800&display=swap', [], null);
    if (is_front_page()) {
        
/*
wp_enqueue_style(
    'ccia-hero',
    $base . '/assets/ccia-hero.css',
    ['ccia-style'],
    '0.2.1'
);
*/

        wp_register_script('ccia-data', false, [], '0.2.0', true);
        wp_enqueue_script('ccia-data');
        wp_add_inline_script('ccia-data', 'window.CCIA_CONTENT=' . wp_json_encode(ccia_theme_public_data(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';window.CCIA_ASSETS=' . wp_json_encode(trailingslashit($base . '/assets/')) . ';', 'before');
        wp_enqueue_script('ccia-app', $base . '/assets/app.js', ['ccia-data'], '0.2.1', true);
    }
});
