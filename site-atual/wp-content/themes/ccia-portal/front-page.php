
<?php get_header(); ?>

<main id="conteudo" tabindex="-1" aria-label="Conteúdo do portal CCIA"></main>

<div id="ccia-bcc-staging" hidden>
  <?php echo do_shortcode('[ccia_fluxograma_bcc]'); ?>
</div>

<div id="ccia-bcdia-staging" hidden>
  <?php echo do_shortcode('[ccia_fluxograma_bcdia]'); ?>
</div>

<?php get_footer(); ?>
