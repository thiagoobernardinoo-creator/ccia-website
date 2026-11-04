<?php get_header(); ?>
<main id="conteudo" class="section cream-section ccia-article-page">
  <div class="container ccia-article">
  <?php while (have_posts()) : the_post(); ?>
    <a class="ccia-back" href="<?php echo esc_url(home_url('/#/inicio')); ?>">← Voltar ao portal</a>
    <p class="eyebrow"><?php echo esc_html(get_post_type_object(get_post_type())->labels->singular_name ?? 'Publicação'); ?></p>
    <h1><?php the_title(); ?></h1>
    <p class="ccia-article-meta">Publicado em <?php echo esc_html(get_the_date('d/m/Y')); ?></p>
    <?php if (has_post_thumbnail()) : ?><figure class="ccia-article-cover"><?php the_post_thumbnail('large', ['loading'=>'eager']); ?></figure><?php endif; ?>
    <div class="ccia-article-body"><?php the_content(); ?></div>
    <?php
      $url = get_post_meta(get_the_ID(), '_ccia_url', true);
      if ($url) :
    ?><p><a class="btn btn-red" href="<?php echo esc_url($url); ?>" rel="noopener noreferrer" target="_blank">Abrir recurso / inscrição ↗</a></p><?php endif; ?>
  <?php endwhile; ?>
  </div>
</main>
<?php get_footer(); ?>
