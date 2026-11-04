<!doctype html>
<html <?php language_attributes(); ?>>
<head>
  <meta charset="<?php bloginfo('charset'); ?>">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#0B1E3A">
  <?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a href="#conteudo" class="skip-link">Ir para o conteúdo</a>
<header id="site-header" class="site-header">
  <div class="container header-inner">
    <a class="brand" href="<?php echo esc_url(home_url('/#/inicio')); ?>" aria-label="CCIA — Ir para o início">
      <img src="<?php echo esc_url(get_template_directory_uri() . '/assets/insignia-referencia.png'); ?>" alt="Símbolo gráfico de referência do CCIA" width="58" height="63">
      <span class="brand-text"><strong>CCIA</strong><small>Centro Acadêmico de Ciência<br>da Computação e Ciência de Dados e IA<br><em>UFSCar — Campus Sorocaba</em></small></span>
    </a>
    <nav id="primary-nav" class="primary-nav" aria-label="Navegação principal">
    <?php foreach (['inicio'=>'Início', 'noticias'=>'Notícias', 'agenda'=>'Agenda', 'academico'=>'Acadêmico', 'oportunidades'=>'Oportunidades', 'ccia'=>'O CCIA'] as $slug => $label) : ?>
      <a data-route="<?php echo esc_attr($slug); ?>" href="<?php echo esc_url(home_url('/#/' . $slug)); ?>"><?php echo esc_html($label); ?></a>
    <?php endforeach; ?>
      <a href="<?php echo esc_url(home_url('/portal-de-entidades/')); ?>"<?php if (is_page('portal-de-entidades')) : ?> class="active" aria-current="page"<?php endif; ?>>Entidades</a>
    </nav>
    <?php if (is_front_page()) : ?>
    <div class="header-actions">
      <button class="icon-button" type="button" id="search-toggle" aria-label="Abrir busca" aria-expanded="false"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><circle cx="11" cy="11" r="7"></circle><path d="m16 16 5 5"></path></svg></button>
      <button class="icon-button mobile-menu" type="button" id="menu-toggle" aria-label="Abrir menu" aria-expanded="false"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path d="M4 6h16M4 12h16M4 18h16"></path></svg></button>
    </div>
    <?php else : ?>
    <div class="header-actions"><a href="<?php echo esc_url(home_url('/#/inicio')); ?>" class="btn btn-navy">Voltar ao portal</a></div>
    <?php endif; ?>
  </div>
  <?php if (is_front_page()) : ?>
  <div id="site-search" class="site-search hidden" role="search"><div class="container search-inner"><label for="global-query">Buscar notícias no portal</label><input id="global-query" type="search" placeholder="Notícias e comunicados..."><button id="global-search-submit" class="btn btn-red" type="button">Buscar <span aria-hidden="true">↗</span></button></div></div>
  <?php endif; ?>
</header>
