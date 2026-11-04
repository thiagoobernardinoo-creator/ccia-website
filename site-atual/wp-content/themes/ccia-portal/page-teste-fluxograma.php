
<?php
/*
Template Name: Teste Fluxograma CCIA
*/
get_header();
?>
<main id="conteudo" class="section cream-section">
  <div class="container">
    <?php while (have_posts()) : the_post(); ?>
      <h1><?php the_title(); ?></h1>
      <?php the_content(); ?>
    <?php endwhile; ?>
  </div>
</main>

<?php get_footer(); ?>
