<?php
/**
 * Plugin Name: CCIA — Acessos do Portal
 * Description: Conecta a navegação do portal CCIA às páginas de biblioteca, login e Minha Conta, sem alterar os fluxogramas.
 * Version: 0.1.0
 * Requires PHP: 7.4
 * Text Domain: ccia-portal-acessos
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Retorna o permalink real de uma página publicada. Não supõe que os permalinks
 * estejam configurados em modo amigável e não cria URLs fictícias.
 */
function ccia_portal_acessos_page_url($slug, $title) {
    $page = get_page_by_path($slug, OBJECT, 'page');
    if ($page instanceof WP_Post && $page->post_status === 'publish') {
        return get_permalink($page);
    }

    // A página pode ter um slug customizado; nesse caso, localizar pelo título.
    $pages = get_posts(array(
        'post_type'      => 'page',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'fields'         => 'all',
        'no_found_rows'  => true,
    ));
    foreach ($pages as $candidate) {
        if (trim(wp_strip_all_tags(get_the_title($candidate))) === $title) {
            return get_permalink($candidate);
        }
    }
    return '';
}

add_action('wp_enqueue_scripts', function () {
    if (!is_front_page()) {
        return;
    }

    $base = plugin_dir_url(__FILE__);
    $version = '0.1.0';
    wp_enqueue_style('ccia-portal-acessos', $base . 'assets/acessos.css', array(), $version);
    wp_enqueue_script('ccia-portal-acessos', $base . 'assets/acessos.js', array(), $version, true);

    $config = array(
        'biblioteca' => ccia_portal_acessos_page_url('biblioteca-de-provas-antigas', 'Biblioteca de Provas Antigas'),
        'conta'      => ccia_portal_acessos_page_url('minha-conta', 'Minha Conta'),
        'login'      => ccia_portal_acessos_page_url('entrar-no-ccia', 'Entrar no CCIA'),
        'autenticado'=> is_user_logged_in(),
    );
    wp_add_inline_script('ccia-portal-acessos', 'window.CCIA_PORTAL_ACESSOS = ' . wp_json_encode($config) . ';', 'before');
}, 20);
