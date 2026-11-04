<?php
if (!defined('ABSPATH')) { exit; }
/** Conteúdo administrável sobrevive a futuras mudanças de tema. */
function ccia_register_content_types(): void {
    $types = [
        'ccia_noticia' => ['Notícias', 'Notícia', 'dashicons-megaphone', 'noticias'],
        'ccia_evento' => ['Eventos', 'Evento', 'dashicons-calendar-alt', 'eventos'],
        'ccia_oportunidade' => ['Oportunidades', 'Oportunidade', 'dashicons-lightbulb', 'oportunidades'],
        'ccia_material' => ['Materiais acadêmicos', 'Material acadêmico', 'dashicons-media-document', 'materiais'],
    ];
    foreach ($types as $type => $labels) {
        register_post_type($type, [
            'labels' => ['name' => $labels[0], 'singular_name' => $labels[1], 'add_new_item' => 'Adicionar ' . $labels[1], 'edit_item' => 'Editar ' . $labels[1]],
            'public' => true,
            'show_in_rest' => true,
            'has_archive' => true,
            'rewrite' => ['slug' => $labels[3]],
            'menu_icon' => $labels[2],
            'supports' => ['title', 'editor', 'excerpt', 'thumbnail', 'revisions', 'custom-fields'],
            'taxonomies' => ['ccia_curso', 'ccia_categoria'],
            'show_in_menu' => true,
        ]);
    }
    register_taxonomy('ccia_curso', array_keys($types), [
        'labels' => ['name' => 'Cursos', 'singular_name' => 'Curso'],
        'public' => true, 'hierarchical' => true, 'show_in_rest' => true,
        'rewrite' => ['slug' => 'curso'],
    ]);
    register_taxonomy('ccia_categoria', array_keys($types), [
        'labels' => ['name' => 'Categorias CCIA', 'singular_name' => 'Categoria'],
        'public' => true, 'hierarchical' => true, 'show_in_rest' => true,
        'rewrite' => ['slug' => 'categoria'],
    ]);
}
add_action('init', 'ccia_register_content_types');

/** Categorias podem ser personalizadas; criar curso apenas uma vez. */
function ccia_seed_courses(): void {
    foreach (['CC' => 'Ciência da Computação', 'CDIA' => 'Ciência de Dados e IA', 'AMBOS' => 'Ambos os cursos'] as $slug => $name) {
        if (!term_exists(strtolower($slug), 'ccia_curso')) {
            wp_insert_term($name, 'ccia_curso', ['slug' => strtolower($slug)]);
        }
    }
}
// Executado na ativação; não consulta ou altera termos a cada acesso público.
