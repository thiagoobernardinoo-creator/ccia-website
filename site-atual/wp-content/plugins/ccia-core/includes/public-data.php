<?php
if (!defined('ABSPATH')) { exit; }
function ccia_post_category(int $post_id, string $fallback): string {
    $terms = get_the_terms($post_id, 'ccia_categoria');
    return ($terms && !is_wp_error($terms)) ? mb_strtoupper($terms[0]->name, 'UTF-8') : $fallback;
}
function ccia_post_image(int $post_id): string {
    return get_the_post_thumbnail_url($post_id, 'large') ?: 'placeholder.svg';
}
function ccia_post_blurb(WP_Post $post): string {
    return wp_strip_all_tags($post->post_excerpt ?: wp_trim_words($post->post_content, 32));
}
function ccia_public_feed(): array {
    $news = [];
    foreach (get_posts(['post_type' => 'ccia_noticia', 'post_status' => 'publish', 'posts_per_page' => 30]) as $post) {
        $news[] = [
            'id' => (string) $post->ID,
            'title' => get_the_title($post),
            'tag' => ccia_post_category($post->ID, 'NOTÍCIA'),
            'date' => get_the_date('d/m/Y', $post),
            'excerpt' => ccia_post_blurb($post),
            'body' => ccia_post_blurb($post),
            'image' => ccia_post_image($post->ID),
            'url' => get_permalink($post),
        ];
    }
    $events = [];
    $rows = get_posts([
        'post_type' => 'ccia_evento', 'post_status' => 'publish', 'posts_per_page' => 40,
        'meta_key' => '_ccia_start', 'orderby' => 'meta_value', 'order' => 'ASC',
        'meta_query' => [['key' => '_ccia_start', 'value' => current_time('Y-m-d\TH:i'), 'compare' => '>=', 'type' => 'CHAR']],
    ]);
    foreach ($rows as $post) {
        $start = (string) get_post_meta($post->ID, '_ccia_start', true);
        $dt = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $start, wp_timezone());
        if (!$dt) { continue; }
        $place = (string) get_post_meta($post->ID, '_ccia_place', true);
        $events[] = [
            'id' => (string) $post->ID, 'day' => $dt->format('d'),
            'month' => mb_strtoupper(wp_date('M', $dt->getTimestamp(), wp_timezone()), 'UTF-8'),
            'title' => get_the_title($post), 'detail' => $dt->format('H:i') . ($place ? ' · ' . $place : ''),
            'type' => ccia_post_category($post->ID, 'EVENTO'),
            'about' => ccia_post_blurb($post), 'url' => get_permalink($post),
        ];
    }
    $opportunities = [];
    foreach (get_posts(['post_type' => 'ccia_oportunidade', 'post_status' => 'publish', 'posts_per_page' => 40]) as $post) {
        $deadline = (string) get_post_meta($post->ID, '_ccia_deadline', true);
        $status = strtolower((string) get_post_meta($post->ID, '_ccia_status', true));
        if ($status === 'encerrado' || ($deadline && $deadline < current_time('Y-m-d'))) { continue; }
        $org = (string) get_post_meta($post->ID, '_ccia_organization', true);
        $opportunities[] = [
            'id' => (string) $post->ID, 'title' => get_the_title($post),
            'tag' => ccia_post_category($post->ID, 'OPORTUNIDADE'),
            'subtitle' => $org ?: ccia_post_blurb($post),
            'image' => ccia_post_image($post->ID),
            'place' => (string) get_post_meta($post->ID, '_ccia_place', true),
            'status' => $deadline ? 'Inscrições até ' . date_i18n('d/m/Y', strtotime($deadline)) : ($status === 'informativo' ? 'Informações' : 'Consulte os detalhes'),
            'desc' => ccia_post_blurb($post), 'url' => get_permalink($post),
        ];
    }
    $materials = [];
    foreach (get_posts(['post_type' => 'ccia_material', 'post_status' => 'publish', 'posts_per_page' => 40]) as $post) {
        $external = (string) get_post_meta($post->ID, '_ccia_url', true);
        $materials[] = [
            'title' => get_the_title($post), 'desc' => ccia_post_blurb($post),
            'subject' => (string) get_post_meta($post->ID, '_ccia_subject', true),
            'year' => (string) get_post_meta($post->ID, '_ccia_year', true),
            'url' => $external ?: get_permalink($post),
            'type' => ccia_post_category($post->ID, 'MATERIAL'),
        ];
    }
    $links = [
        'avaliacoes' => (string) get_option('ccia_avaliacoes_url', ''),
        'entidades' => ((string) get_option('ccia_entidades_url', '')) ?: 'https://www.ufscar.br/sorocaba/o-campus/entidades',
        'gradeCC' => 'https://www.dcomp.ufscar.br/matriz-curricular/',
        'dcomp' => 'https://www.dcomp.ufscar.br/',
    ];
    return [
        'news' => $news, 'events' => $events, 'opportunities' => $opportunities,
        'materialFiles' => $materials, 'links' => $links,
        'graphs' => [
            'CC' => json_decode((string) get_option('ccia_graph_cc', ''), true) ?: [],
            'CDIA' => json_decode((string) get_option('ccia_graph_cdia', ''), true) ?: [],
        ],
    ];
}
