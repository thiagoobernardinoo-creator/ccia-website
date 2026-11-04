<?php
/**
 * Template público da página Áreas de Pesquisa CCIA.
 * Aplicado SOMENTE a páginas que contêm [ccia_areas_pesquisa].
 * Usa cabeçalho e rodapé do tema ativo; não altera o restante do portal.
 */
if (!defined('ABSPATH')) { exit; }
get_header();
?>
<main id="ccia-pesquisa-conteudo" class="ccia-pesquisa-pagina" role="main">
    <div class="ccia-pesquisa-largura">
        <h1 class="ccia-pesquisa-acessivel">Áreas de Pesquisa</h1>
        <?php echo do_shortcode('[ccia_areas_pesquisa]'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
    </div>
</main>
<?php get_footer(); ?>
