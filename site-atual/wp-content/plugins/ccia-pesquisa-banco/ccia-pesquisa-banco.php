<?php
/**
 * Plugin Name: CCIA — Áreas de Pesquisa e Banco de Horas
 * Description: Página de pesquisa editável e carteira privada de horas do CCIA/BitSão, com importação CSV, solicitações de certificados e pontos de integração.
 * Version: 1.0.3
 * Requires PHP: 7.4
 * Text Domain: ccia-pesquisa-banco
 */
if (!defined('ABSPATH')) { exit; }

final class CCIA_Pesquisa_Banco {
    const VERSION = '1.0.3';
    const CAP = 'ccia_gerir_banco';
    private static $instance = null;
    private $tb_lanc;
    private $tb_ped;
    private $acoes = array(
        'semestre_avaliado' => 'Avaliar semestre completo (conjunto validado)',
        'formula_aprovada' => 'Cadastrar fórmula de notas válida e inédita',
        'evento_presenca' => 'Participar de evento CCIA (presença validada)',
        'pesquisa_validada' => 'Participar de pesquisa do CCIA (participação validada)',
    );
    public static function init() {
        if (!self::$instance) { self::$instance = new self(); }
        return self::$instance;
    }
    private function __construct() {
        global $wpdb;
        $this->tb_lanc = $wpdb->prefix.'ccia_banco_lancamentos';
        $this->tb_ped = $wpdb->prefix.'ccia_banco_pedidos';
        add_action('init', array($this,'register_cpt'));
        add_action('add_meta_boxes', array($this,'research_meta_box'));
        add_action('save_post_ccia_pesquisa', array($this,'save_research_meta'));
        add_action('add_meta_boxes_ccia_docente', array($this,'research_docente_meta_box'));
        add_action('save_post_ccia_docente', array($this,'save_research_docente_meta'));
        add_action('admin_enqueue_scripts', array($this,'research_docente_admin_assets'));
        add_action('init', array($this,'maybe_cleanup_example_research'), 21);
        add_shortcode('ccia_areas_pesquisa', array($this,'research_shortcode'));
        add_shortcode('ccia_banco_ccia', array($this,'bank_shortcode'));
        add_action('wp_enqueue_scripts', array($this,'assets'));
        // Corrige temas que não chamam the_content() no modelo padrão de páginas.
        // A substituição afeta APENAS a página que contém [ccia_areas_pesquisa].
        add_action('wp_enqueue_scripts', array($this,'maybe_enqueue_research_assets'), 20);
        add_filter('template_include', array($this,'maybe_research_template'), 99);
        add_action('admin_menu', array($this,'admin_menu'));
        add_action('admin_post_ccia_banco_csv', array($this,'csv_import'));
        add_action('admin_post_ccia_banco_lancamento', array($this,'manual_entry'));
        add_action('admin_post_ccia_banco_solicitar', array($this,'certificate_request'));
        add_action('admin_post_ccia_banco_atualizar_pedido', array($this,'update_request'));
        add_action('admin_post_ccia_banco_regras', array($this,'save_rates'));
        add_action('admin_post_ccia_banco_exportar', array($this,'export_csv'));
        add_action('show_user_profile', array($this,'user_permissions'));
        add_action('edit_user_profile', array($this,'user_permissions'));
        add_action('personal_options_update', array($this,'save_permissions'));
        add_action('edit_user_profile_update', array($this,'save_permissions'));
        // Somente os eventos efetivamente emitidos por outras integrações acionam créditos automáticos.
        add_action('ccia_avaliacao_publicada', function($uid,$event_id){$this->award_action('avaliacao_publicada',$uid,$event_id);},10,2);
        add_action('ccia_material_aprovado', function($uid,$event_id){$this->award_action('material_aprovado',$uid,$event_id);},10,2);
        add_action('ccia_evento_presenca_validada', function($uid,$event_id){$this->award_action('evento_presenca',$uid,$event_id);},10,2);
        add_action('ccia_pesquisa_participacao_validada', function($uid,$event_id){$this->award_action('pesquisa_validada',$uid,$event_id);},10,2);
        // O módulo de avaliações ainda precisará emitir o evento somente após validação do conjunto do semestre.
        add_action('ccia_semestre_avaliacao_validada', function($uid,$event_id){$this->award_action('semestre_avaliado',$uid,$event_id);},10,2);
    }
    public static function activate() {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        $t1=$wpdb->prefix.'ccia_banco_lancamentos';
        $t2=$wpdb->prefix.'ccia_banco_pedidos';
        require_once ABSPATH.'wp-admin/includes/upgrade.php';
        dbDelta("CREATE TABLE $t1 (
          id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
          user_id bigint(20) unsigned NOT NULL,
          tipo varchar(24) NOT NULL,
          quantidade decimal(12,2) NOT NULL,
          atividade varchar(190) NOT NULL,
          referencia varchar(160) NOT NULL,
          origem varchar(35) NOT NULL,
          ocorrido_em date NOT NULL,
          criado_em datetime NOT NULL,
          autor_id bigint(20) unsigned NOT NULL DEFAULT 0,
          PRIMARY KEY  (id),
          UNIQUE KEY evento_unico (user_id,tipo,origem,referencia),
          KEY por_usuario (user_id,tipo)
        ) $charset;");
        dbDelta("CREATE TABLE $t2 (
          id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
          user_id bigint(20) unsigned NOT NULL,
          tipo varchar(24) NOT NULL,
          quantidade decimal(12,2) NOT NULL,
          situacao varchar(24) NOT NULL DEFAULT 'solicitado',
          observacao text NULL,
          solicitado_em datetime NOT NULL,
          atualizado_em datetime NOT NULL,
          gestor_id bigint(20) unsigned NOT NULL DEFAULT 0,
          PRIMARY KEY  (id),
          KEY solicitacoes (user_id,tipo,situacao)
        ) $charset;");
        $role=get_role('administrator'); if($role){$role->add_cap(self::CAP);}
        self::init()->register_cpt();
        flush_rewrite_rules();
    }
    public function register_cpt() {
        register_post_type('ccia_pesquisa', array(
            'labels'=>array('name'=>'Áreas de Pesquisa CCIA','singular_name'=>'Área de pesquisa','add_new_item'=>'Adicionar área de pesquisa','edit_item'=>'Editar área de pesquisa'),
            'public'=>false, 'show_ui'=>true, 'show_in_menu'=>true, 'supports'=>array('title','editor','page-attributes'),
            'show_in_rest'=>true, 'menu_icon'=>'dashicons-lightbulb',
        ));
        // Professores são cadastrados individualmente pela equipe, nunca predefinidos.
        register_post_type('ccia_docente', array(
            'labels'=>array('name'=>'Docentes / Pesquisadores','singular_name'=>'Docente / pesquisador','add_new_item'=>'Adicionar pesquisador','edit_item'=>'Editar pesquisador'),
            'public'=>false, 'show_ui'=>true, 'show_in_menu'=>'edit.php?post_type=ccia_pesquisa',
            'supports'=>array('title','editor'), 'show_in_rest'=>false,
        ));
    }
    /**
     * Em instalações antigas a V1.0.0 preencheu 12 áreas demonstrativas sem solicitação.
     * Move para a LIXEIRA SOMENTE as versões intactas, sem dados próprios adicionados
     * por gestores. Conteúdo editado ou registros criados pela equipe são preservados.
     */
    public function maybe_cleanup_example_research() {
        if (get_option('ccia_pesquisa_demo_cleanup_v102')) { return; }
        $examples=array(
            'Inteligência Artificial'=>array('Sistemas capazes de aprender, raciocinar e apoiar decisões.','IA e dados'),
            'Ciência de Dados'=>array('Análise, interpretação e comunicação de informações em grandes conjuntos de dados.','IA e dados'),
            'Aprendizado de Máquina'=>array('Métodos que identificam padrões e constroem modelos preditivos.','IA e dados'),
            'Segurança e Privacidade'=>array('Proteção de sistemas, redes e informações em ambientes digitais.','Sistemas'),
            'Redes e Sistemas Distribuídos'=>array('Infraestruturas computacionais, comunicação e sistemas em escala.','Sistemas'),
            'Engenharia de Software'=>array('Métodos e ferramentas para construir e manter sistemas confiáveis.','Sistemas'),
            'Interação Humano–Computador'=>array('Interfaces, acessibilidade e experiência das pessoas com a tecnologia.','Interfaces'),
            'Computação Gráfica e Visualização'=>array('Representação visual, análise gráfica e experiências interativas.','Interfaces'),
            'Linguagens de Programação'=>array('Fundamentos, projeto e análise de linguagens e programas.','Fundamentos'),
            'Teoria da Computação'=>array('Algoritmos, complexidade, lógica e fundamentos matemáticos.','Fundamentos'),
            'Robótica e Sistemas Embarcados'=>array('Integração entre algoritmos, sensores e sistemas físicos.','Interdisciplinar'),
            'Computação e Sociedade'=>array('Impactos sociais, ética e aplicações responsáveis da computação.','Interdisciplinar'),
        );
        $found=get_posts(array('post_type'=>'ccia_pesquisa','post_status'=>array('publish','draft','pending','private'),'posts_per_page'=>-1,'suppress_filters'=>true));
        foreach($found as $p){
            if(!isset($examples[$p->post_title])){continue;}
            $expected=$examples[$p->post_title];
            if($p->post_content!==$expected[0] || get_post_meta($p->ID,'_ccia_grupo',true)!==$expected[1]){continue;}
            $has_personal_content=false;
            foreach(array('_ccia_docentes','_ccia_labs','_ccia_link','_ccia_opor') as $meta_key){
                if(trim((string)get_post_meta($p->ID,$meta_key,true))!==''){$has_personal_content=true;break;}
            }
            if(!$has_personal_content){wp_trash_post($p->ID);}
        }
        update_option('ccia_pesquisa_demo_cleanup_v102',1,false);
    }
    public function research_docente_meta_box() {
        add_meta_box('ccia_docente_info','Informações do pesquisador',array($this,'research_docente_meta_form'),'ccia_docente','normal','high');
    }
    public function research_docente_meta_form($post) {
        wp_nonce_field('ccia_docente_save','ccia_docente_nonce');
        $areas=get_posts(array('post_type'=>'ccia_pesquisa','post_status'=>array('publish','draft'),'posts_per_page'=>-1,'orderby'=>'title','order'=>'ASC'));
        $selected=(int)get_post_meta($post->ID,'_ccia_docente_area',true);
        echo '<p><strong>Como cadastrar:</strong> escreva o nome do docente no título, coloque a biografia verificada no editor, escolha a área e selecione a foto institucional abaixo. Publique somente depois de conferir todos os dados.</p>';
        echo '<p><label for="ccia_docente_area"><strong>Área de pesquisa vinculada</strong></label><br><select name="ccia_docente_area" id="ccia_docente_area" style="width:100%;max-width:650px"><option value="0">— Escolha uma área já cadastrada —</option>';
        foreach($areas as $area){echo '<option value="'.esc_attr($area->ID).'" '.selected($selected,$area->ID,false).'>'.esc_html($area->post_title).'</option>';}
        echo '</select></p>';
        $lines=get_post_meta($post->ID,'_ccia_docente_linhas',true);
        $url=get_post_meta($post->ID,'_ccia_docente_link',true);
        $image_id=absint(get_post_meta($post->ID,'_ccia_docente_foto',true));
        echo '<p><label for="ccia_docente_linhas"><strong>Linhas de pesquisa do docente</strong></label><br><input type="text" id="ccia_docente_linhas" name="ccia_docente_linhas" value="'.esc_attr($lines).'" class="widefat" /></p>';
        echo '<p><label for="ccia_docente_link"><strong>Perfil institucional / Lattes / página oficial (URL)</strong></label><br><input type="url" id="ccia_docente_link" name="ccia_docente_link" value="'.esc_attr($url).'" class="widefat" /></p>';
        echo '<div class="ccia-docente-foto-admin"><p><strong>Foto do docente (somente imagem autorizada ou institucional)</strong></p>';
        echo '<div class="ccia-docente-preview">'.($image_id?wp_get_attachment_image($image_id,'medium',false,array('style'=>'max-width:180px;height:auto;display:block')):'').'</div>';
        echo '<input type="hidden" id="ccia_docente_foto" name="ccia_docente_foto" value="'.esc_attr($image_id).'" />';
        echo '<p><button type="button" class="button" id="ccia-docente-choose-image">Selecionar fotografia</button> <button type="button" class="button" id="ccia-docente-remove-image">Remover fotografia</button></p></div>';
    }
    public function save_research_docente_meta($post_id) {
        if(!isset($_POST['ccia_docente_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['ccia_docente_nonce'])),'ccia_docente_save') || (defined('DOING_AUTOSAVE')&&DOING_AUTOSAVE) || wp_is_post_revision($post_id) || !current_user_can('edit_post',$post_id)){return;}
        $area=isset($_POST['ccia_docente_area'])?absint($_POST['ccia_docente_area']):0;
        if($area && get_post_type($area)!=='ccia_pesquisa'){$area=0;}
        update_post_meta($post_id,'_ccia_docente_area',$area);
        if(isset($_POST['ccia_docente_linhas'])){update_post_meta($post_id,'_ccia_docente_linhas',sanitize_text_field(wp_unslash($_POST['ccia_docente_linhas'])));}
        if(isset($_POST['ccia_docente_link'])){update_post_meta($post_id,'_ccia_docente_link',esc_url_raw(wp_unslash($_POST['ccia_docente_link'])));}
        $image_id=isset($_POST['ccia_docente_foto'])?absint($_POST['ccia_docente_foto']):0;
        if($image_id && !wp_attachment_is_image($image_id)){$image_id=0;}
        update_post_meta($post_id,'_ccia_docente_foto',$image_id);
    }
    public function research_docente_admin_assets($hook) {
        if(!in_array($hook,array('post.php','post-new.php'),true)){return;}
        $screen=get_current_screen();
        if(!$screen || $screen->post_type!=='ccia_docente'){return;}
        wp_enqueue_media();
        wp_enqueue_script('ccia-docente-admin',plugins_url('assets/ccia-docente-admin.js',__FILE__),array('jquery','media-views'),self::VERSION,true);
    }
    public function research_meta_box(){add_meta_box('ccia_pesquisa_detalhes','Informações verificadas da área',array($this,'research_meta_form'),'ccia_pesquisa','normal','default');}
    public function research_meta_form($post){
        wp_nonce_field('ccia_pesquisa_save','ccia_pesquisa_nonce');
        $fields=array('_ccia_grupo'=>'Categoria / eixo de pesquisa (definido pelo CCIA)','_ccia_docentes'=>'Docentes (campo legado; para incluir fotos, use o menu Docentes / Pesquisadores)','_ccia_labs'=>'Laboratórios / grupos da UFSCar (somente confirmados)','_ccia_link'=>'Link institucional para saber mais (URL)','_ccia_opor'=>'Oportunidade atual (confirmada; texto opcional)');
        echo '<p>Não preencha professores, laboratórios ou oportunidades sem confirmação oficial.</p>';
        foreach($fields as $key=>$label){$v=get_post_meta($post->ID,$key,true);echo '<p><label for="'.esc_attr($key).'"><strong>'.esc_html($label).'</strong></label><br><input style="width:100%" type="'.($key==='_ccia_link'?'url':'text').'" id="'.esc_attr($key).'" name="'.esc_attr($key).'" value="'.esc_attr($v).'" /></p>';}
    }
    public function save_research_meta($post_id){
        if(!isset($_POST['ccia_pesquisa_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['ccia_pesquisa_nonce'])),'ccia_pesquisa_save') || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) || !current_user_can('edit_post',$post_id)){return;}
        foreach(array('_ccia_grupo','_ccia_docentes','_ccia_labs','_ccia_link','_ccia_opor') as $key){if(isset($_POST[$key])){$v=wp_unslash($_POST[$key]);update_post_meta($post_id,$key,$key==='_ccia_link'?esc_url_raw($v):sanitize_text_field($v));}}
    }
    public function assets(){
        wp_register_style('ccia-pesquisa-banco',plugins_url('assets/ccia-pesquisa-banco.css',__FILE__),array(),self::VERSION);
        wp_register_script('ccia-pesquisa-banco',plugins_url('assets/ccia-pesquisa-banco.js',__FILE__),array(),self::VERSION,true);
    }
    private function load_assets(){wp_enqueue_style('ccia-pesquisa-banco');wp_enqueue_script('ccia-pesquisa-banco');}
    /** Determina se a página corrente contém o shortcode de pesquisa. */
    private function is_research_page(){
        if (!is_singular('page')) { return false; }
        $page = get_queried_object();
        return ($page instanceof WP_Post)
            && has_shortcode((string) $page->post_content, 'ccia_areas_pesquisa');
    }
    /** Carrega CSS no <head>, antes do momento em que o shortcode é renderizado. */
    public function maybe_enqueue_research_assets(){
        if ($this->is_research_page()) { $this->load_assets(); }
    }
    /** Usa somente na página de pesquisa um modelo que efetivamente renderiza o shortcode. */
    public function maybe_research_template($template){
        if (!$this->is_research_page()) { return $template; }
        $custom = plugin_dir_path(__FILE__) . 'templates/areas-de-pesquisa.php';
        return is_readable($custom) ? $custom : $template;
    }

    private function research_area_url($id) {
        return add_query_arg('ccia_area',absint($id),get_permalink(get_queried_object_id()));
    }
    private function research_detail($area) {
        $group=get_post_meta($area->ID,'_ccia_grupo',true);
        $labs=get_post_meta($area->ID,'_ccia_labs',true);
        $external=get_post_meta($area->ID,'_ccia_link',true);
        $opportunities=get_post_meta($area->ID,'_ccia_opor',true);
        $legacy_docentes=get_post_meta($area->ID,'_ccia_docentes',true);
        $people=get_posts(array('post_type'=>'ccia_docente','post_status'=>'publish','posts_per_page'=>100,'orderby'=>'title','order'=>'ASC','meta_query'=>array(array('key'=>'_ccia_docente_area','value'=>(string)$area->ID,'compare'=>'='))));
        ob_start(); ?>
        <section class="ccia-feature ccia-research ccia-research-single" aria-label="Detalhes da área de pesquisa">
          <a class="ccia-research-back" href="<?php echo esc_url(get_permalink(get_queried_object_id())); ?>">← Todas as áreas de pesquisa</a>
          <div class="ccia-feature-intro">
            <?php if($group): ?><span class="ccia-feature-kicker"><?php echo esc_html($group); ?></span><?php endif; ?>
            <h2><?php echo esc_html(get_the_title($area)); ?></h2>
            <?php if(trim(wp_strip_all_tags($area->post_content))!==''): ?><div class="ccia-research-area-intro"><?php echo wp_kses_post(wpautop($area->post_content)); ?></div><?php endif; ?>
          </div>
          <?php if($people): ?>
          <h3 class="ccia-research-section-heading">Docentes e pesquisadores</h3>
          <div class="ccia-research-people">
            <?php foreach($people as $person):
              $photo=absint(get_post_meta($person->ID,'_ccia_docente_foto',true));
              $lines=get_post_meta($person->ID,'_ccia_docente_linhas',true);
              $profile=get_post_meta($person->ID,'_ccia_docente_link',true);
            ?>
            <article class="ccia-research-person">
              <?php if($photo): ?><div class="ccia-research-person-photo"><?php echo wp_get_attachment_image($photo,'medium',false,array('loading'=>'lazy','alt'=>'Fotografia de '.get_the_title($person))); ?></div><?php endif; ?>
              <div class="ccia-research-person-info">
                <h4><?php echo esc_html(get_the_title($person)); ?></h4>
                <?php if($lines): ?><p class="ccia-research-person-lines"><strong>Pesquisa:</strong> <?php echo esc_html($lines); ?></p><?php endif; ?>
                <?php if(trim(wp_strip_all_tags($person->post_content))!==''): ?><div class="ccia-research-person-bio"><?php echo wp_kses_post(wpautop($person->post_content)); ?></div><?php endif; ?>
                <?php if($profile): ?><a href="<?php echo esc_url($profile); ?>" target="_blank" rel="noopener noreferrer">Consultar perfil institucional ↗</a><?php endif; ?>
              </div>
            </article>
            <?php endforeach; ?>
          </div>
          <?php elseif(!$legacy_docentes): ?>
            <p class="ccia-research-detail-notice">Os perfis dos docentes desta área ainda serão adicionados pela equipe do CCIA.</p>
          <?php endif; ?>
          <?php if($legacy_docentes): ?><section class="ccia-research-extra"><h3>Docentes vinculados</h3><p><?php echo esc_html($legacy_docentes); ?></p></section><?php endif; ?>
          <?php if($labs): ?><section class="ccia-research-extra"><h3>Laboratórios e grupos</h3><p><?php echo esc_html($labs); ?></p></section><?php endif; ?>
          <?php if($opportunities): ?><section class="ccia-research-extra"><h3>Oportunidades divulgadas pelo CCIA</h3><p><?php echo esc_html($opportunities); ?></p></section><?php endif; ?>
          <?php if($external): ?><p><a class="ccia-research-official-link" href="<?php echo esc_url($external); ?>" target="_blank" rel="noopener noreferrer">Consultar página institucional da área ↗</a></p><?php endif; ?>
          <p class="ccia-research-footnote">O conteúdo é alimentado pela equipe do CCIA. A divulgação não confirma disponibilidade de vagas nem substitui informações oficiais da universidade.</p>
        </section>
        <?php return ob_get_clean();
    }
    public function research_shortcode(){
        $this->load_assets();
        // Somente registros publicados MANUALMENTE pela gestão aparecem.
        $areas=get_posts(array('post_type'=>'ccia_pesquisa','post_status'=>'publish','posts_per_page'=>100,'orderby'=>array('menu_order'=>'ASC','title'=>'ASC')));
        $detail_id=isset($_GET['ccia_area'])?absint($_GET['ccia_area']):0;
        if($detail_id){
            $detail=get_post($detail_id);
            if($detail && $detail->post_type==='ccia_pesquisa' && $detail->post_status==='publish'){
                return $this->research_detail($detail);
            }
        }
        ob_start(); ?>
        <section class="ccia-feature ccia-research" aria-label="Áreas de pesquisa">
          <div class="ccia-feature-intro">
            <span class="ccia-feature-kicker">PESQUISA E CONHECIMENTO · CCIA</span>
            <h2>Áreas de <em>pesquisa.</em></h2>
            <?php if($areas): ?>
              <p>Conheça as áreas de pesquisa cadastradas pela equipe do CCIA. Clique em uma área para consultar seus docentes, linhas de pesquisa e informações publicadas.</p>
            <?php else: ?>
              <p>Esta seção está sendo construída e abastecida pela equipe do CCIA. Em breve, você encontrará áreas de pesquisa e informações verificadas sobre docentes e iniciativas da UFSCar Sorocaba.</p>
            <?php endif; ?>
          </div>
          <?php if(!$areas): ?>
            <div class="ccia-research-coming-soon" role="status">
              <span class="ccia-research-coming-icon" aria-hidden="true">✳</span>
              <div><span class="ccia-research-coming-label">EM DESENVOLVIMENTO</span><h3>Estamos preparando esta seção.</h3><p>As informações serão publicadas gradualmente, conforme forem cadastradas e verificadas pelo CCIA.</p></div>
            </div>
          <?php else: ?>
            <div class="ccia-research-filters"><label class="ccia-visually-hidden" for="ccia-pesquisa-busca">Buscar áreas</label><input id="ccia-pesquisa-busca" class="ccia-research-search" type="search" placeholder="Buscar uma área de interesse…" /><div class="ccia-research-chips"><button type="button" class="is-selected" data-group="todos" aria-pressed="true">Todas</button><?php
            $groups=array();foreach($areas as $a){$g=get_post_meta($a->ID,'_ccia_grupo',true);if($g){$groups[$g]=true;}}
            foreach(array_keys($groups) as $g){echo '<button type="button" data-group="'.esc_attr($g).'" aria-pressed="false">'.esc_html($g).'</button>';}?></div></div>
            <div class="ccia-research-grid">
            <?php foreach($areas as $a):
                $group=get_post_meta($a->ID,'_ccia_grupo',true);
                $description=wp_trim_words(wp_strip_all_tags($a->post_content),28,'…');
            ?>
              <article class="ccia-research-card" data-group="<?php echo esc_attr($group); ?>" data-search="<?php echo esc_attr(remove_accents(strtolower($a->post_title.' '.$description.' '.$group))); ?>">
                <a class="ccia-research-card-link" href="<?php echo esc_url($this->research_area_url($a->ID)); ?>">
                  <span class="ccia-research-card-top"><span><?php echo esc_html($group?$group:'Pesquisa'); ?></span><span class="ccia-research-arrow" aria-hidden="true">↗</span></span>
                  <strong><?php echo esc_html(get_the_title($a)); ?></strong>
                  <?php if($description): ?><span class="ccia-research-desc"><?php echo esc_html($description); ?></span><?php endif; ?>
                  <span class="ccia-research-discover">Conhecer a área <span aria-hidden="true">↗</span></span>
                </a>
              </article>
            <?php endforeach; ?></div>
            <p class="ccia-research-empty" hidden>Nenhuma área corresponde à busca.</p>
          <?php endif; ?>
          <p class="ccia-research-footnote">A equipe do CCIA é responsável pelo cadastro e atualização das informações. Este catálogo não substitui os canais institucionais da UFSCar.</p>
        </section><?php return ob_get_clean();
    }
    private function has_cap(){return current_user_can(self::CAP);}
    public function user_permissions($user){
        if(!current_user_can('promote_users')){return;}
        wp_nonce_field('ccia_banco_permissao','ccia_banco_permissao_nonce');
        echo '<h2>CCIA — Banco de horas</h2><table class="form-table"><tr><th>Permissão</th><td><label><input type="checkbox" name="ccia_gestor_perm" value="1" '.checked($user->has_cap(self::CAP),true,false).' /> Permitir que este membro gerencie planilhas, créditos e solicitações CCIA</label></td></tr></table>';
    }
    public function save_permissions($user_id){
        if(!current_user_can('promote_users')||!current_user_can('edit_user',$user_id)||!isset($_POST['ccia_banco_permissao_nonce'])||!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['ccia_banco_permissao_nonce'])),'ccia_banco_permissao')){return;}
        $user=new WP_User($user_id);
        if(in_array('administrator',$user->roles,true)){return;}
        if(!empty($_POST['ccia_gestor_perm'])){$user->add_cap(self::CAP);}else{$user->remove_cap(self::CAP);}
    }
    public function admin_menu(){
        add_menu_page('Banco CCIA','Banco CCIA',self::CAP,'ccia-banco',array($this,'admin_page'),'dashicons-chart-bar',31);
    }
    private function valid_type($t){return in_array($t,array('complementares','extensao','bitsao'),true);}
    private function insert_entry($uid,$type,$qty,$activity,$ref,$source,$date,$author=0){
        global $wpdb;
        $uid=absint($uid);$qty=round((float)$qty,2);$type=sanitize_key($type);
        if(!$uid || !get_userdata($uid) || !$this->valid_type($type) || abs($qty)<0.01 || abs($qty)>100000 || !$ref || !$activity || !preg_match('/^\d{4}-\d{2}-\d{2}$/',$date) || !checkdate((int)substr($date,5,2),(int)substr($date,8,2),(int)substr($date,0,4))){return false;}
        if($type==='bitsao' && floor($qty)!==$qty){return false;}
        // Uma mesma atividade não deve ser contabilizada simultaneamente como extensão e complementar.
        if($qty>0 && in_array($type,array('extensao','complementares'),true)){
            $other=$type==='extensao'?'complementares':'extensao';
            $already=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$this->tb_lanc} WHERE user_id=%d AND referencia=%s AND tipo=%s AND quantidade>0",$uid,$ref,$other));
            if($already){return false;}
        }
        return $wpdb->insert($this->tb_lanc,array('user_id'=>$uid,'tipo'=>$type,'quantidade'=>$qty,'atividade'=>sanitize_text_field($activity),'referencia'=>sanitize_text_field($ref),'origem'=>sanitize_key($source),'ocorrido_em'=>$date,'criado_em'=>current_time('mysql'),'autor_id'=>absint($author)),array('%d','%s','%f','%s','%s','%s','%s','%s','%d'))!==false;
    }
    public function get_total($uid,$type){
        global $wpdb;
        if(!$this->valid_type($type) || !$uid){return 0;}
        return max(0,(float)$wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(quantidade),0) FROM {$this->tb_lanc} WHERE user_id=%d AND tipo=%s",absint($uid),$type)));
    }
    public function award_action($kind,$uid,$event_id){
        // Avaliações isoladas e envio de provas/materiais NÃO geram pontos.
        if(in_array($kind,array('avaliacao_publicada','material_aprovado'),true)){return false;}
        if(!isset($this->acoes[$kind]) || !is_numeric($uid) || !$event_id){return false;}
        $user=get_userdata(absint($uid));if(!$user || !preg_match('/@estudante\.ufscar\.br$/i',$user->user_email)){return false;}
        $rates=get_option('ccia_banco_rates',array());
        $defaults=array('semestre_avaliado'=>20,'formula_aprovada'=>15,'evento_presenca'=>15,'pesquisa_validada'=>15);
        $points=isset($rates[$kind])?absint($rates[$kind]):($defaults[$kind]??0);
        if(!$points){return false;}
        return $this->insert_entry($uid,'bitsao',$points,$this->acoes[$kind],sanitize_key($kind).'-'.sanitize_text_field((string)$event_id),'site',current_time('Y-m-d'),0);
    }
    private function format_amount($value,$kind){return number_format_i18n((float)$value,$kind==='bitsao'?0:1).($kind==='bitsao'?'':'h');}
    private function active_pending($uid,$type){
        global $wpdb;
        return (float)$wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(quantidade),0) FROM {$this->tb_ped} WHERE user_id=%d AND tipo=%s AND situacao IN ('solicitado','em_analise','emitido')",$uid,$type));
    }
    public function bank_shortcode(){
        $this->load_assets();
        if(!is_user_logged_in()){return '<section class="ccia-feature ccia-bank"><p>Entre com sua conta institucional para visualizar suas horas e seu BitSão. <a href="'.esc_url(wp_login_url(get_permalink())).'">Entrar na minha conta</a></p></section>';}
        global $wpdb;
        $uid=get_current_user_id();
        $rows=$wpdb->get_results($wpdb->prepare("SELECT tipo,quantidade,atividade,ocorrido_em,origem FROM {$this->tb_lanc} WHERE user_id=%d ORDER BY ocorrido_em DESC,id DESC LIMIT 80",$uid));
        $requests=$wpdb->get_results($wpdb->prepare("SELECT id,tipo,quantidade,situacao,solicitado_em,observacao FROM {$this->tb_ped} WHERE user_id=%d ORDER BY id DESC LIMIT 20",$uid));
        $totals=array();foreach(array('complementares','extensao','bitsao') as $t){$totals[$t]=$this->get_total($uid,$t);}
        $sub=isset($_GET['ccia_solicitacao'])?sanitize_key(wp_unslash($_GET['ccia_solicitacao'])):'';
        ob_start(); ?>
        <section class="ccia-feature ccia-bank" aria-label="Banco CCIA pessoal">
          <div class="ccia-feature-intro"><span class="ccia-feature-kicker">MINHA CONTA · ACESSO PRIVADO</span><h2>Meu Banco <em>CCIA.</em></h2><p>Suas participações em atividades organizadas ou realizadas com o Centro Acadêmico, reunidas em um só lugar.</p></div>
          <div class="ccia-bank-alert"><strong>Importante:</strong> estes saldos registram <b>somente atividades do CCIA</b>. O Centro Acadêmico não gerencia as horas totais de sua graduação e não valida automaticamente créditos acadêmicos. A aceitação pela UFSCar depende das regras da coordenação e da ProEx, conforme a atividade.</div>
          <div class="ccia-bank-grid">
            <div class="ccia-bank-tile"><span>HORAS COMPLEMENTARES · CCIA</span><strong><?php echo esc_html($this->format_amount($totals['complementares'],'complementares')); ?></strong><small>Participação em atividades e projetos do CCIA</small></div>
            <div class="ccia-bank-tile"><span>HORAS DE EXTENSÃO · CCIA</span><strong><?php echo esc_html($this->format_amount($totals['extensao'],'extensao')); ?></strong><small>Projetos vinculados às atividades extensionistas pertinentes</small></div>
            <div class="ccia-bank-tile ccia-bank-points"><span>BIT<span aria-hidden="true">★</span>SÃO</span><strong><?php echo esc_html($this->format_amount($totals['bitsao'],'bitsao')); ?></strong><small>Moeda virtual comunitária para futuras recompensas</small></div>
          </div>
          <div class="ccia-bank-two-col"><div class="ccia-bank-panel">
            <h3>Solicitar comprovante ou certificado</h3><p>A gestão analisará o pedido e orientará a emissão de documento pertinente. Para extensão, a certificação oficial depende do procedimento aplicável na UFSCar.</p>
            <?php if($sub==='ok'): ?><p class="ccia-bank-success" role="status">Solicitação registrada. Acompanhe o andamento abaixo.</p><?php elseif($sub==='erro'): ?><p class="ccia-bank-error" role="alert">Não foi possível solicitar. Verifique se há novas horas disponíveis.</p><?php endif; ?>
            <?php foreach(array('complementares'=>'Horas complementares','extensao'=>'Horas de extensão') as $t=>$label): $eligible=max(0,$totals[$t]-$this->active_pending($uid,$t)); ?>
            <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post" class="ccia-bank-request"><input type="hidden" name="action" value="ccia_banco_solicitar"/><input type="hidden" name="tipo" value="<?php echo esc_attr($t); ?>"/><?php wp_nonce_field('ccia_banco_solicitar_'.$t); ?><div><b><?php echo esc_html($label); ?></b><small><?php echo esc_html($this->format_amount($eligible,$t)); ?> ainda não solicitadas</small></div><button type="submit" <?php disabled($eligible<=0); ?>>Solicitar emissão ↗</button></form>
            <?php endforeach; ?>
            <?php if($requests): ?><h4>Minhas solicitações</h4><div class="ccia-bank-requests"><?php foreach($requests as $req): ?><p><b><?php echo esc_html($req->tipo==='extensao'?'Extensão':'Complementares'); ?> · <?php echo esc_html($this->format_amount($req->quantidade,$req->tipo)); ?></b><span><?php echo esc_html($req->situacao); ?> · <?php echo esc_html(date_i18n('d/m/Y',strtotime($req->solicitado_em))); ?></span><?php if($req->observacao): ?><small><?php echo esc_html($req->observacao); ?></small><?php endif; ?></p><?php endforeach; ?></div><?php endif; ?>
          </div><div class="ccia-bank-panel"><h3>Como ganhar BitSão?</h3><p>Contribua com a comunidade. Os créditos são atribuídos após validação da atividade e conforme as regras publicadas pela gestão.</p>
          <ul class="ccia-bank-rewards"><li><span>★</span>Avaliar semestre completo <small>Após validação do conjunto</small></li><li><span>★</span>Compartilhar fórmula de notas <small>Após aprovação pelo CCIA</small></li><li><span>★</span>Participar de eventos CCIA <small>Presença confirmada</small></li><li><span>★</span>Participar de pesquisas <small>Participação validada</small></li></ul><p class="ccia-bank-quiet">Os BitSão poderão ser trocados futuramente por brindes ou descontos em produtos do CCIA. Resgates ainda não estão disponíveis.</p>
          </div></div>
          <div class="ccia-bank-panel ccia-bank-history"><h3>Histórico de movimentações</h3>
          <?php if(!$rows): ?><p>Nenhum lançamento registrado até agora. Suas atividades aparecerão aqui quando forem confirmadas.</p><?php else: ?><div class="ccia-bank-table-wrap"><table><thead><tr><th>Data</th><th>Atividade</th><th>Categoria</th><th>Movimentação</th></tr></thead><tbody><?php foreach($rows as $entry): ?><tr><td><?php echo esc_html(date_i18n('d/m/Y',strtotime($entry->ocorrido_em))); ?></td><td><?php echo esc_html($entry->atividade); ?></td><td><?php echo esc_html($entry->tipo==='bitsao'?'BitSão':($entry->tipo==='extensao'?'Extensão':'Complementares')); ?></td><td class="ccia-bank-numeric"><?php echo esc_html(($entry->quantidade>0?'+':'').$this->format_amount($entry->quantidade,$entry->tipo)); ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div>
        </section><?php return ob_get_clean();
    }
    public function certificate_request(){
        if(!is_user_logged_in()){auth_redirect();}
        $uid=get_current_user_id();$type=isset($_POST['tipo'])?sanitize_key(wp_unslash($_POST['tipo'])):'';
        if(!in_array($type,array('extensao','complementares'),true) || !isset($_POST['_wpnonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce'])),'ccia_banco_solicitar_'.$type)){wp_die('Solicitação inválida.',403);}
        $eligible=round($this->get_total($uid,$type)-$this->active_pending($uid,$type),2);
        $state='erro';
        if($eligible>0){
            global $wpdb;
            $ok=$wpdb->insert($this->tb_ped,array('user_id'=>$uid,'tipo'=>$type,'quantidade'=>$eligible,'situacao'=>'solicitado','observacao'=>'','solicitado_em'=>current_time('mysql'),'atualizado_em'=>current_time('mysql'),'gestor_id'=>0),array('%d','%s','%f','%s','%s','%s','%s','%d'));
            if($ok){$state='ok';}
        }
        $to=wp_get_referer();if(!$to){$to=home_url('/minha-conta/');}
        wp_safe_redirect(add_query_arg('ccia_solicitacao',$state,remove_query_arg('ccia_solicitacao',$to)));exit;
    }
    private function admin_message($text,$type='success'){
        set_transient('ccia_banco_notice_'.get_current_user_id(),array('text'=>$text,'type'=>$type),MINUTE_IN_SECONDS);
        wp_safe_redirect(admin_url('admin.php?page=ccia-banco'));exit;
    }
    public function admin_page(){
        if(!$this->has_cap()){wp_die('Acesso não autorizado.',403);}
        global $wpdb;
        $notice=get_transient('ccia_banco_notice_'.get_current_user_id());delete_transient('ccia_banco_notice_'.get_current_user_id());
        $requests=$wpdb->get_results("SELECT p.*,u.user_email FROM {$this->tb_ped} p LEFT JOIN {$wpdb->users} u ON u.ID=p.user_id ORDER BY p.id DESC LIMIT 80");
        $last=$wpdb->get_results("SELECT l.*,u.user_email FROM {$this->tb_lanc} l LEFT JOIN {$wpdb->users} u ON u.ID=l.user_id ORDER BY l.id DESC LIMIT 40");
        $rates=get_option('ccia_banco_rates',array());
        $defaults=array('semestre_avaliado'=>20,'formula_aprovada'=>15,'evento_presenca'=>15,'pesquisa_validada'=>15);
        ?>
        <div class="wrap"><h1>Banco CCIA · Planilhas e gestão</h1>
          <p>Controle exclusivo das atividades do CCIA. As horas lançadas não equivalem à validação acadêmica pela UFSCar. Os saldos de cada estudante são privados.</p>
          <?php if($notice): ?><div class="notice notice-<?php echo esc_attr($notice['type']); ?> is-dismissible"><p><?php echo esc_html($notice['text']); ?></p></div><?php endif; ?>
          <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(340px,1fr));gap:16px;max-width:1140px">
            <div class="postbox" style="padding:18px"><h2>Importar planilha CSV</h2>
              <p>Exporte sua planilha como CSV UTF-8 (separado por vírgula ou ponto e vírgula). Cada linha representa uma movimentação individual. Uma mesma referência não será lançada duas vezes para o mesmo aluno, categoria e origem.</p>
              <p><a href="<?php echo esc_url(plugins_url('modelo-importacao.csv',__FILE__)); ?>" download>Baixar modelo de planilha ↧</a></p>
              <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post" enctype="multipart/form-data">
                <input type="hidden" name="action" value="ccia_banco_csv" /><?php wp_nonce_field('ccia_banco_csv'); ?>
                <p><input type="file" name="ccia_csv" accept=".csv,text/csv" required /></p>
                <p><button class="button button-primary" type="submit">Importar lançamentos</button></p>
              </form>
              <p><small>Cabeçalhos obrigatórios: <code>email,tipo,quantidade,atividade,referencia,data</code>. Categorias: <code>complementares</code>, <code>extensao</code>, <code>bitsao</code>. Data: AAAA-MM-DD. Quantidade negativa faz correção contábil. Use uma referência única por atividade e aluno.</small></p>
            </div>
            <div class="postbox" style="padding:18px"><h2>Lançamento individual</h2>
              <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
                <input type="hidden" name="action" value="ccia_banco_lancamento" /><?php wp_nonce_field('ccia_banco_lancamento'); ?>
                <p><label>E-mail institucional<br><input type="email" name="email" class="regular-text" placeholder="aluno@estudante.ufscar.br" required></label></p>
                <p><label>Caixinha<br><select name="tipo"><option value="complementares">Horas complementares</option><option value="extensao">Horas de extensão</option><option value="bitsao">BitSão</option></select></label></p>
                <p><label>Quantidade (negativo = correção)<br><input type="number" name="quantidade" step="0.01" min="-100000" max="100000" required></label></p>
                <p><label>Atividade / justificativa<br><input type="text" name="atividade" class="regular-text" maxlength="190" required></label></p>
                <p><label>Referência para evitar duplicação (opcional)<br><input type="text" name="referencia" class="regular-text" maxlength="160" placeholder="ex.: projeto-2026-turma-1"></label></p>
                <p><label>Data da atividade<br><input type="date" name="data" value="<?php echo esc_attr(current_time('Y-m-d')); ?>" required></label></p>
                <p><button class="button button-primary" type="submit">Confirmar lançamento</button></p>
              </form>
            </div>
            <div class="postbox" style="padding:18px"><h2>Regras de BitSão</h2>
              <p>Defina os valores antes de ativar recompensas automáticas. Zero desativa o crédito automático daquele tipo de ação. Cada atividade precisa ser integrada e validada no módulo original.</p>
              <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
                <input type="hidden" name="action" value="ccia_banco_regras" /><?php wp_nonce_field('ccia_banco_regras'); ?>
                <?php foreach($this->acoes as $key=>$label): ?><p><label><?php echo esc_html($label); ?><br><input type="number" name="rates[<?php echo esc_attr($key); ?>]" min="0" max="10000" step="1" value="<?php echo esc_attr(isset($rates[$key])?absint($rates[$key]):($defaults[$key]??0)); ?>" /> BitSão</label></p><?php endforeach; ?>
                <p><button class="button button-primary">Salvar regras</button></p>
              </form>
            </div>
            <div class="postbox" style="padding:18px"><h2>Exportar histórico</h2>
              <p>Baixe um CSV de auditoria para conferir os lançamentos no banco.</p>
              <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post"><input type="hidden" name="action" value="ccia_banco_exportar" /><?php wp_nonce_field('ccia_banco_exportar'); ?><button class="button">Exportar CSV ↧</button></form>
              <p><small>Conceda permissão aos membros responsáveis em <b>Usuários → Editar usuário → CCIA — Banco de horas</b>.</small></p>
            </div>
          </div>
          <h2>Solicitações de certificados ou declarações</h2>
          <p>As solicitações são recebidas aqui. Em extensão, a emissão oficial deve seguir o fluxo institucional aplicável; a mudança de status no site não gera certificado oficial.</p>
          <div style="overflow:auto;max-width:1200px"><table class="widefat striped"><thead><tr><th>Aluno</th><th>Tipo</th><th>Horas</th><th>Data</th><th>Andamento / observações</th></tr></thead><tbody>
          <?php if(!$requests): ?><tr><td colspan="5">Nenhuma solicitação recebida.</td></tr><?php endif; ?>
          <?php foreach($requests as $r): ?><tr><td><?php echo esc_html($r->user_email); ?></td><td><?php echo esc_html($r->tipo); ?></td><td><?php echo esc_html($this->format_amount($r->quantidade,$r->tipo)); ?></td><td><?php echo esc_html($r->solicitado_em); ?></td><td>
            <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
            <input type="hidden" name="action" value="ccia_banco_atualizar_pedido" /><input type="hidden" name="pedido" value="<?php echo esc_attr($r->id); ?>" /><?php wp_nonce_field('ccia_banco_pedido_'.$r->id); ?>
            <select name="situacao"><?php foreach(array('solicitado'=>'Solicitado','em_analise'=>'Em análise','emitido'=>'Emitido / orientado','indeferido'=>'Indeferido') as $key=>$label): ?><option value="<?php echo esc_attr($key); ?>" <?php selected($r->situacao,$key); ?>><?php echo esc_html($label); ?></option><?php endforeach; ?></select><br>
            <textarea name="observacao" rows="2" style="width:100%;max-width:330px" placeholder="Orientações, retirada, informações de validação"><?php echo esc_textarea($r->observacao); ?></textarea><br><button class="button button-small">Atualizar</button></form>
          </td></tr><?php endforeach; ?></tbody></table></div>
          <h2>Últimos lançamentos</h2><div style="overflow:auto;max-width:1200px"><table class="widefat striped"><thead><tr><th>Usuário</th><th>Tipo</th><th>Movimentação</th><th>Atividade</th><th>Referência</th><th>Origem</th><th>Data</th></tr></thead><tbody>
          <?php foreach($last as $e): ?><tr><td><?php echo esc_html($e->user_email); ?></td><td><?php echo esc_html($e->tipo); ?></td><td><?php echo esc_html($e->quantidade); ?></td><td><?php echo esc_html($e->atividade); ?></td><td><?php echo esc_html($e->referencia); ?></td><td><?php echo esc_html($e->origem); ?></td><td><?php echo esc_html($e->ocorrido_em); ?></td></tr><?php endforeach; ?>
          <?php if(!$last): ?><tr><td colspan="7">Ainda não há lançamentos.</td></tr><?php endif; ?></tbody></table></div>
        </div><?php
    }
    private function require_manager($nonce){
        if(!$this->has_cap()){wp_die('Acesso não autorizado.',403);}
        check_admin_referer($nonce);
    }
    public function manual_entry(){
        $this->require_manager('ccia_banco_lancamento');
        $email=isset($_POST['email'])?sanitize_email(wp_unslash($_POST['email'])):'';
        $user=get_user_by('email',$email);
        if(!$user || !preg_match('/@estudante\.ufscar\.br$/i',$email)){$this->admin_message('Usuário com e-mail institucional não encontrado.','error');}
        $type=isset($_POST['tipo'])?sanitize_key(wp_unslash($_POST['tipo'])):'';
        $qty=isset($_POST['quantidade'])?(float)str_replace(',','.',wp_unslash($_POST['quantidade'])):0;
        $label=isset($_POST['atividade'])?sanitize_text_field(wp_unslash($_POST['atividade'])):'';
        $ref=isset($_POST['referencia'])?sanitize_text_field(wp_unslash($_POST['referencia'])):'';
        $date=isset($_POST['data'])?sanitize_text_field(wp_unslash($_POST['data'])):'';
        if(!$ref){$ref=wp_generate_uuid4();}
        $ok=$this->insert_entry($user->ID,$type,$qty,$label,$ref,'manual',$date,get_current_user_id());
        $this->admin_message($ok?'Lançamento realizado com sucesso.':'Lançamento rejeitado: verifique os campos ou uma referência duplicada.',$ok?'success':'error');
    }
    public function csv_import(){
        $this->require_manager('ccia_banco_csv');
        if(empty($_FILES['ccia_csv']['tmp_name']) || !is_uploaded_file($_FILES['ccia_csv']['tmp_name']) || $_FILES['ccia_csv']['size']>2*1024*1024){$this->admin_message('Arquivo inválido ou maior que 2 MB.','error');}
        $filename=sanitize_file_name($_FILES['ccia_csv']['name']);
        if(strtolower(pathinfo($filename,PATHINFO_EXTENSION))!=='csv'){$this->admin_message('Envie um arquivo .csv.','error');}
        $file=fopen($_FILES['ccia_csv']['tmp_name'],'r');
        if(!$file){$this->admin_message('Não foi possível abrir o CSV.','error');}
        $first=fgets($file);if($first===false){fclose($file);$this->admin_message('Arquivo vazio.','error');}
        $sep=substr_count($first,';')>substr_count($first,',')?';':',';
        rewind($file);$headers=fgetcsv($file,0,$sep);
        if(!$headers){fclose($file);$this->admin_message('Cabeçalho inválido.','error');}
        $headers=array_map(function($h){return strtolower(trim(preg_replace('/^\xEF\xBB\xBF/','',$h)));},$headers);
        $required=array('email','tipo','quantidade','atividade','referencia','data');
        if(count(array_diff($required,$headers))){fclose($file);$this->admin_message('O CSV precisa conter: '.implode(', ',$required).'.','error');}
        $count=0;$bad=0;$total=0;
        while(($data=fgetcsv($file,0,$sep))!==false && $total<5000){$total++;
            if(count($data)!==count($headers)){$bad++;continue;}
            $row=array_combine($headers,$data);
            $email=sanitize_email(trim($row['email']));$user=get_user_by('email',$email);
            $kind=sanitize_key(trim($row['tipo']));$ref=sanitize_text_field(trim($row['referencia']));
            $qty=str_replace(',','.',trim($row['quantidade']));
            if(!$user || !preg_match('/@estudante\.ufscar\.br$/i',$email) || !$ref || !is_numeric($qty)){$bad++;continue;}
            $ok=$this->insert_entry($user->ID,$kind,(float)$qty,trim($row['atividade']),$ref,'planilha',trim($row['data']),get_current_user_id());
            if($ok){$count++;}else{$bad++;}
        }
        fclose($file);
        $this->admin_message("Importação finalizada: $count inseridos; $bad ignorados por duplicação ou erro. Máximo processado: 5000 linhas.",$bad?'warning':'success');
    }
    public function update_request(){
        $id=isset($_POST['pedido'])?absint($_POST['pedido']):0;
        $this->require_manager('ccia_banco_pedido_'.$id);
        $status=isset($_POST['situacao'])?sanitize_key(wp_unslash($_POST['situacao'])):'';
        if(!$id || !in_array($status,array('solicitado','em_analise','emitido','indeferido'),true)){$this->admin_message('Solicitação inválida.','error');}
        global $wpdb;
        $ok=$wpdb->update($this->tb_ped,array('situacao'=>$status,'observacao'=>isset($_POST['observacao'])?sanitize_textarea_field(wp_unslash($_POST['observacao'])):'','atualizado_em'=>current_time('mysql'),'gestor_id'=>get_current_user_id()),array('id'=>$id),array('%s','%s','%s','%d'),array('%d'));
        $this->admin_message($ok!==false?'Solicitação atualizada.':'Erro ao atualizar solicitação.',$ok!==false?'success':'error');
    }
    public function save_rates(){
        $this->require_manager('ccia_banco_regras');
        $rates=array();$raw=isset($_POST['rates']) && is_array($_POST['rates'])?wp_unslash($_POST['rates']):array();
        foreach($this->acoes as $key=>$title){$rates[$key]=min(10000,max(0,isset($raw[$key])?absint($raw[$key]):0));}
        update_option('ccia_banco_rates',$rates,false);
        $this->admin_message('Regras de pontuação salvas. Créditos automáticos dependem da validação da atividade no módulo correspondente.');
    }
    private function csv_cell($str){$str=(string)$str;if(preg_match('/^[\s]*[=+\-@]/u',$str)){return "'".$str;}return $str;}
    public function export_csv(){
        $this->require_manager('ccia_banco_exportar');
        global $wpdb;
        $rows=$wpdb->get_results("SELECT l.*,u.user_email FROM {$this->tb_lanc} l LEFT JOIN {$wpdb->users} u ON u.ID=l.user_id ORDER BY l.id DESC LIMIT 30000",ARRAY_A);
        nocache_headers();header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="ccia-banco-'.gmdate('Y-m-d').'.csv"');
        $f=fopen('php://output','w');fwrite($f,"\xEF\xBB\xBF");fputcsv($f,array('id','email','tipo','quantidade','atividade','referencia','origem','data','autor_id'));
        foreach($rows as $r){fputcsv($f,array_map(array($this,'csv_cell'),array($r['id'],$r['user_email'],$r['tipo'],$r['quantidade'],$r['atividade'],$r['referencia'],$r['origem'],$r['ocorrido_em'],$r['autor_id'])));}
        fclose($f);exit;
    }
}
CCIA_Pesquisa_Banco::init();
register_activation_hook(__FILE__,array('CCIA_Pesquisa_Banco','activate'));
/** API de integração para o calculador já existente. */
function ccia_banco_total_horas_usuario($user_id,$tipo='extensao'){
    return CCIA_Pesquisa_Banco::init()->get_total(absint($user_id),$tipo);
}
/** API pública para conceder BitSão uma única vez por ação validada. */
function ccia_banco_creditar_bitsao($acao,$user_id,$id_da_atividade){
    return CCIA_Pesquisa_Banco::init()->award_action($acao,$user_id,$id_da_atividade);
}
