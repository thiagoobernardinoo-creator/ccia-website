<?php get_header(); ?>
<main id="conteudo" class="section cream-section ccia-article-page"><div class="container ccia-article">
<h1><?php echo esc_html(is_archive() ? get_the_archive_title() : 'Publicações'); ?></h1>
<?php if (have_posts()) : while (have_posts()) : the_post(); ?>
  <article class="ccia-list-post"><h2><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2><p><?php echo esc_html(get_the_excerpt()); ?></p></article>
<?php endwhile; the_posts_pagination(); else : ?><p>Nenhuma publicação disponível.</p><?php endif; ?>
</div></main>
<?php get_footer(); ?>
