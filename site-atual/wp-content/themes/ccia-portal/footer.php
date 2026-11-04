<footer class="footer">
  <div class="container footer-main">
    <div class="footer-brand"><div class="footer-logo"><img src="<?php echo esc_url(get_template_directory_uri() . '/assets/insignia-referencia.png'); ?>" alt="" width="60" height="72"><span><strong>CCIA</strong><small>Centro Acadêmico de Ciência da<br>Computação e Ciência de Dados e IA<br>UFSCar · Campus Sorocaba</small></span></div><p>Ciência, pessoas, tecnologia e territórios.</p></div>
    <div><h3>Navegação</h3><?php foreach (['inicio'=>'Início','noticias'=>'Notícias','agenda'=>'Agenda','academico'=>'Acadêmico','oportunidades'=>'Oportunidades','ccia'=>'O CCIA'] as $slug => $title) : ?><a href="<?php echo esc_url(home_url('/#/' . $slug)); ?>"><?php echo esc_html($title); ?></a><?php endforeach; ?><a href="<?php echo esc_url(home_url('/portal-de-entidades/')); ?>">Entidades</a></div>
    <div><h3>Recursos acadêmicos</h3><a href="<?php echo esc_url(home_url('/#/academico#fluxograma')); ?>">Fluxograma</a><a href="<?php echo esc_url(home_url('/#/academico#materiais')); ?>">Materiais</a><a href="<?php echo esc_url(home_url('/#/academico#ferramentas')); ?>">Ferramentas</a><a href="https://www.dcomp.ufscar.br/" target="_blank" rel="noopener noreferrer">DComp ↗</a></div>
    <div><h3>Contato e comunidade</h3><p>UFSCar — Campus Sorocaba<br>Sorocaba, São Paulo</p><p class="footer-small">Canais oficiais de contato serão cadastrados pela gestão.</p></div>
  </div>
  <div class="footer-bottom"><div class="container"><span>© <?php echo esc_html(wp_date('Y')); ?> CCIA · UFSCar Sorocaba</span><span>Feito por e para estudantes. <b>♥</b></span></div></div>
</footer>
<?php if (is_front_page()) : ?>
<div class="toast" id="toast" role="status" aria-live="polite"></div>
<dialog id="detail-dialog" class="detail-dialog"><div id="dialog-inner"></div><button id="dialog-close" type="button" class="dialog-close" aria-label="Fechar janela">×</button></dialog>
<?php endif; ?>
<?php wp_footer(); ?>
</body></html>
