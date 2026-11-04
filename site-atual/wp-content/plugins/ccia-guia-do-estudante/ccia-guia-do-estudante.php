<?php
/**
 * Plugin Name: CCIA — Guia do Estudante
 * Description: Guia acadêmico, simulador do Índice de Desempate (ID/IRA) e orientador de estágio e conclusão para BCC e BCDIA.
 * Version: 1.0.1
 * Author: Centro Acadêmico CCIA — UFSCar Sorocaba
 * Text Domain: ccia-guia
 */
if (!defined('ABSPATH')) exit;

final class CCIA_Guia_Do_Estudante {
    private const VER = '1.0.1';
    private const META = '_ccia_guia_cenarios_id_v1';
    private const SLUG = 'guia-do-estudante';
    private const CPT = 'ccia_guia_artigo';

    public static function init(): void {
        add_action('init', [__CLASS__, 'cpt']);
        add_shortcode('ccia_guia_estudante', [__CLASS__, 'shortcode']);
        add_filter('template_include', [__CLASS__, 'template'], 99);
        add_action('wp_enqueue_scripts', [__CLASS__, 'enqueue']);
        add_action('wp_ajax_ccia_guia_salvar_cenarios', [__CLASS__, 'save']);
        add_action('add_meta_boxes', [__CLASS__, 'metabox']);
        add_action('save_post_' . self::CPT, [__CLASS__, 'save_metabox']);
        add_action('admin_notices', [__CLASS__, 'notice']);
    }
    public static function cpt(): void {
        register_post_type(self::CPT, [
            'labels' => ['name'=>'Guia CCIA', 'singular_name'=>'Artigo do guia', 'add_new_item'=>'Adicionar orientação', 'edit_item'=>'Editar orientação', 'menu_name'=>'Guia CCIA'],
            'public'=>false, 'show_ui'=>true, 'show_in_menu'=>true, 'show_in_rest'=>true, 'menu_icon'=>'dashicons-welcome-learn-more',
            'capability_type'=>'post', 'map_meta_cap'=>true, 'supports'=>['title','editor','excerpt','page-attributes','revisions'],
        ]);
    }
    public static function activate(): void {
        self::cpt();
        $page = get_page_by_path(self::SLUG, OBJECT, 'page');
        if (!$page) {
            $id = wp_insert_post([
                'post_type'=>'page','post_status'=>'publish','post_name'=>self::SLUG,
                'post_title'=>'Guia do Estudante','post_content'=>'[ccia_guia_estudante]'
            ], true);
            if (!is_wp_error($id)) update_option('ccia_guia_page_id', (int)$id);
        } elseif (strpos((string)$page->post_content, '[ccia_guia_estudante]') === false) {
            // Nunca sobrescrever uma página já existente sem autorização.
            update_option('ccia_guia_existing_page_warning', 1);
        }
        self::seed();
        flush_rewrite_rules();
    }
    public static function notice(): void {
        if (!current_user_can('edit_pages') || !get_option('ccia_guia_existing_page_warning')) return;
        echo '<div class="notice notice-warning"><p>CCIA Guia: a página /guia-do-estudante/ já existia. Insira o shortcode <code>[ccia_guia_estudante]</code> nela para exibir o guia; nada foi sobrescrito.</p></div>';
    }
    private static function source(string $url, string $label='Fonte oficial'): string {
        return '<p class="ccia-source"><a href="'.esc_url($url).'" rel="noopener noreferrer" target="_blank">'.esc_html($label).' ↗</a></p>';
    }
    private static function seeds(): array {
        $reg = 'https://www.prograd.ufscar.br/pt-br/assets/arquivos/conselho-de-graduacao/regimento-geral-dos-cursos-de-graduacao';
        $ppc_bcc = 'https://www.prograd.ufscar.br/pt-br/assets/arquivos/cursos/cursos-oferecidos/ciencias-da-computacao/ciencias-da-computacao-sorocaba-projeto-pedagogico.pdf';
        $ppc_bcdia = 'https://www.prograd.ufscar.br/pt-br/cursos/cursos-oferecidos/ciencia-de-dados-e-ia/ciencia-de-dados-e-ia';
        return [
          ['Matrícula, ajustes e trancamento','matricula','Matrícula e trancamento',1,'Entenda a diferença entre trancar uma disciplina e interromper temporariamente o curso.',
            '<h3>Trancar o curso ou cancelar uma disciplina?</h3><p><strong>Trancamento de matrícula</strong> é uma interrupção temporária do curso. Não é a mesma coisa que desistir ou cancelar uma atividade curricular específica. Os procedimentos e prazos dependem do calendário acadêmico vigente.</p><p>Segundo o Regimento, a solicitação de trancamento do curso ocorre no período previsto no calendário, a partir da renovação de matrícula até 50% do período letivo. A regra geral limita a três períodos de trancamento em cursos semestrais, no máximo dois consecutivos; existem exceções que exigem análise. Em regra, o trancamento é concedido por um período letivo, e é preciso renovar a matrícula no período seguinte; casos de ingressantes também têm restrições próprias. O período de trancamento não é computado no prazo de integralização, conforme as normas citadas.</p><p><strong>Antes de agir:</strong> confira sua situação no SIGA, o calendário acadêmico e as consequências sobre disciplinas e bolsas; em casos especiais, consulte a ProGrad.</p>'.self::source('https://www.fisica.ufscar.br/pt-br/duvidas-frequentes/trancamento-de-matricula','UFSCar: trancamento de matrícula').self::source($reg,'Regimento Geral da Graduação')],
          ['Horas complementares e extensão','horas','Horas e extensão',2,'O que conta, como comprovar e a diferença entre horas complementares e de extensão.',
            '<h3>São exigências diferentes</h3><p><strong>Atividades complementares</strong> são experiências acadêmicas, científicas ou culturais validadas pela coordenação, mediante comprovantes e de acordo com os limites do PPC. <strong>Extensão curricular</strong> tem carga própria e regras específicas de integralização: não suponha que um certificado conte simultaneamente nas duas modalidades.</p><p><strong>BCC — PPC 2017:</strong> 90 horas complementares e 330 horas de extensão. <strong>BCDIA — PPC janeiro/2026:</strong> 90 horas complementares e 332 horas de extensão. Ambos preveem pelo menos dois tipos de atividades complementares. O que vale para você depende da matriz atribuída ao seu ingresso.</p><p>Guarde certificados com identificação, data e carga horária. Consulte a coordenação sobre como solicitar validação e evite contar a mesma atividade duas vezes. A solicitação pode exigir formulário, documentos originais ou certificados conforme a matriz e as regras vigentes.</p>'.self::source($ppc_bcc,'PPC de BCC Sorocaba').self::source($ppc_bcdia,'PPC de BCDIA — ingresso 2026')],
          ['Transferências e aproveitamento','transferencias','Transferências',3,'Transferência interna e externa, dispensa e equivalência de disciplinas.',
            '<h3>Transferência interna</h3><p>É o processo para estudantes da própria UFSCar concorrerem a vagas ociosas em outro curso, conforme as regras e carreiras permitidas. Depende de edital e critérios de elegibilidade.</p><h3>Transferência externa</h3><p>É destinada a estudantes de outras instituições de ensino superior. Também depende de edital, disponibilidade de vagas e classificação.</p><h3>Equivalência de disciplinas</h3><p>O aproveitamento requer análise de conteúdos, carga horária e histórico. No Regimento, há exigência geral de pelo menos 75% de similaridade de conteúdo e carga horária compatível; o resultado não é automático para todos os casos. Reúna histórico, ementas e planos de ensino e encaminhe o pedido nos prazos indicados pela coordenação ou edital.</p>'.self::source('https://www.prograd.ufscar.br/pt-br/estudantes/transferencia-interna','Transferência interna — ProGrad').self::source('https://www.prograd.ufscar.br/pt-br/cursos/transferencia-externa','Transferência externa — ProGrad')],
          ['Formatura e documentos','formatura','Formatura',4,'Integralização curricular, colação de grau, histórico e diploma.',
            '<h3>O que falta para formar?</h3><p>Não basta concluir as disciplinas obrigatórias. Também é necessário integralizar optativas, extensão, atividades complementares e as atividades de conclusão previstas no seu PPC, respeitando os respectivos requisitos.</p><p>Depois da integralização, confira orientações sobre colação de grau, diploma e emissão de documentos nos canais oficiais da ProGrad. A situação e os lançamentos válidos são os registrados no SIGA; o portal do CCIA é apenas apoio. Para colação e diploma, consulte os procedimentos da Secretaria de Registro Acadêmico e da ProGrad.</p>'.self::source('https://www.prograd.ufscar.br/pt-br/contato','ProGrad — contatos por serviço')],
          ['IRA, ID e inscrições','id','IRA / ID',5,'Para que serve o antigo IRA, o que entra no cálculo e quando ele importa.',
            '<h3>IRA agora é ID</h3><p>A denominação formal é <strong>Índice de Desempate para Inscrição em Atividades Curriculares (ID)</strong>. O índice considera notas e créditos inscritos/cursados, além de desistências e suspensões ou cancelamentos. O Regimento estabelece seu uso <strong>exclusivamente como desempate nas inscrições em atividades curriculares</strong>; outras situações podem usar outros critérios.</p><p>O resultado do simulador não substitui o índice recalculado oficialmente pelo SIGA. Se alguma disciplina foi dispensada, aproveitada ou teve situação especial, confirme como o SIGA contabiliza essa atividade.</p>'.self::source('https://www.ies.ufscar.br/pt-br/area-do-aluno/duvidas-frequentes','UFSCar: pergunta “O que é IRA?”').self::source($reg,'Regimento, artigos 197–200 e Apêndice G')],
          ['Estágios e conclusão de curso','estagios','Estágios e TCC',6,'Entenda os tipos de estágio, o TCE e as rotas de estágio e pesquisa em cada curso.',
            '<h3>Obrigatório x não obrigatório</h3><p>A natureza do estágio depende do PPC. O estágio <strong>não obrigatório</strong> é uma atividade opcional; sua realização, por si só, não substitui atividades obrigatórias de conclusão. Para iniciar estágio, é essencial formalizar o <strong>Termo de Compromisso de Estágio (TCE)</strong>, com supervisão e acompanhamento previstos. O termo deve ser assinado pelas partes antes do início das atividades; o estágio requer professor orientador e supervisão no local, além dos relatórios previstos.</p><p><strong>Estágio + TCC?</strong> Nas matrizes BCC 2017 e BCDIA 2026 existem percursos alternativos ou mistos com estágio e atividades de pesquisa. Não é correto afirmar que todos precisam cumprir separadamente estágio completo e TCC tradicional. Consulte o orientador interativo acima e confirme pré/co-requisitos com a coordenação.</p>'.self::source('https://www.prograd.ufscar.br/pt-br/estudantes/estagios/estagios','Estágios — ProGrad').self::source('https://www.prograd.ufscar.br/pt-br/contato','Contatos oficiais da ProGrad').self::source($ppc_bcc,'PPC BCC 2017').self::source($ppc_bcdia,'PPC BCDIA 2026')],
        ];
    }
    private static function seed(): void {
        foreach (self::seeds() as $spec) {
            [$title,$slug,$label,$order,$excerpt,$body]=$spec;
            $existing = get_posts(['post_type'=>self::CPT,'post_status'=>'any','meta_key'=>'_ccia_guia_seed_key','meta_value'=>$slug,'posts_per_page'=>1,'fields'=>'ids']);
            if ($existing) continue;
            $pid = wp_insert_post(['post_type'=>self::CPT,'post_status'=>'publish','post_title'=>$title,'post_excerpt'=>$excerpt,'post_content'=>$body,'menu_order'=>$order],true);
            if (!is_wp_error($pid)) {
                update_post_meta($pid,'_ccia_guia_seed_key',$slug);
                update_post_meta($pid,'_ccia_guia_label',$label);
                update_post_meta($pid,'_ccia_guia_course','ambos');
            }
        }
    }
    public static function metabox(): void {
        add_meta_box('ccia_guia_opts','Exibição no Guia CCIA',[__CLASS__,'metabox_html'],self::CPT,'side');
    }
    public static function metabox_html(WP_Post $post): void {
        wp_nonce_field('ccia_guia_meta','ccia_guia_meta_nonce');
        $course=get_post_meta($post->ID,'_ccia_guia_course',true) ?: 'ambos';
        echo '<p><label for="ccia_guia_course">Disponível para:</label><br><select id="ccia_guia_course" name="ccia_guia_course">';
        foreach (['ambos'=>'BCC e BCDIA','bcc'=>'BCC','bcdia'=>'BCDIA'] as $k=>$label) echo '<option value="'.esc_attr($k).'"'.selected($course,$k,false).'>'.esc_html($label).'</option>';
        echo '</select></p><p>Use o campo “Resumo” para a descrição do cartão e “Ordem” para alterar a posição. O corpo aceita links e textos formatados.</p>';
    }
    public static function save_metabox(int $post_id): void {
        if (!isset($_POST['ccia_guia_meta_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['ccia_guia_meta_nonce'])),'ccia_guia_meta') || !current_user_can('edit_post',$post_id)) return;
        $v=isset($_POST['ccia_guia_course'])?sanitize_key(wp_unslash($_POST['ccia_guia_course'])):'ambos';
        if (in_array($v,['ambos','bcc','bcdia'],true)) update_post_meta($post_id,'_ccia_guia_course',$v);
    }
    public static function template(string $template): string {
        if (is_page(self::SLUG)) return plugin_dir_path(__FILE__) . 'page-guia.php';
        return $template;
    }
    private static function page_url(): string { return home_url('/'.self::SLUG.'/'); }
    public static function enqueue(): void {
        if (is_page(self::SLUG)) {
            wp_enqueue_style('ccia-guia',plugin_dir_url(__FILE__).'assets/guia.css',[],self::VER);
            wp_enqueue_script('ccia-guia',plugin_dir_url(__FILE__).'assets/guia.js',[],self::VER,true);
            $user_id=get_current_user_id();
            $saved=$user_id ? get_user_meta($user_id,self::META,true) : [];
            if (!is_array($saved)) $saved=[];
            wp_localize_script('ccia-guia','CCIA_GUIA',[
                'ajax'=>admin_url('admin-ajax.php'), 'nonce'=>wp_create_nonce('ccia_guia_salvar'),
                'logged'=>is_user_logged_in(), 'canSave'=>self::can_save(), 'saved'=>$saved,
                'importCourses'=>self::course_progress(), 'preferred'=>(string)get_user_meta(get_current_user_id(),'_ccia_curso_preferido',true), 'url'=>self::page_url(),
            ]);
        } elseif (is_front_page()) {
            wp_enqueue_script('ccia-guia-link',plugin_dir_url(__FILE__).'assets/links.js',[],self::VER,true);
            wp_localize_script('ccia-guia-link','CCIA_GUIA_LINK',['url'=>self::page_url()]);
        }
    }
    private static function can_save(): bool {
        if (!is_user_logged_in()) return false;
        if (current_user_can('manage_options')) return true;
        $user=wp_get_current_user();
        return in_array('ccia_estudante',(array)$user->roles,true) && get_user_meta($user->ID,'_ccia_email_verificado',true)==='1';
    }
    private static function course_progress(): array {
        if (!self::can_save()) return [];
        $all=get_user_meta(get_current_user_id(),'_ccia_progresso_academico_v1',true);
        $out=[];
        foreach (['bcc','bcdia'] as $course) {
            $taken = is_array($all) ? ($all[$course] ?? []) : [];
            if (!is_array($taken)) continue;
            $file=WP_PLUGIN_DIR.'/ccia-fluxograma-'.$course.'/assets/data/'.$course.'.json';
            if (!is_readable($file)) continue;
            $data=json_decode((string)file_get_contents($file),true);
            foreach (($data['disciplinas'] ?? []) as $row) {
                if (!is_array($row)) continue;
                $id=sanitize_key((string)($row['id'] ?? ''));
                $status=$taken['fixed'][$id] ?? '';
                if (!in_array($status,['aprovada','reprovada'],true)) continue;
                $credits=(int)($row['creditos'] ?? 0);
                if ($credits < 1 && !empty($row['horas'])) $credits = (int) round((int)$row['horas'] / 15);
                if ($credits < 1 || $credits > 40) continue;
                $out[]=['course'=>$course,'id'=>$id,'name'=>sanitize_text_field((string)($row['nome'] ?? $id)),'credits'=>$credits,'status'=>$status];
            }
        }
        return array_slice($out,0,200);
    }
    public static function save(): void {
        if (!self::can_save()) wp_send_json_error(['message'=>'Entre com sua conta institucional para salvar.'],403);
        check_ajax_referer('ccia_guia_salvar','nonce');
        $raw=isset($_POST['payload']) && is_string($_POST['payload']) ? wp_unslash($_POST['payload']) : '';
        if (strlen($raw)>150000) wp_send_json_error(['message'=>'Dados muito grandes.'],413);
        $body=json_decode($raw,true);
        if (!is_array($body)) wp_send_json_error(['message'=>'Formato inválido.'],400);
        $base=$body['base']??[];
        $base_clean=[];
        foreach (['score','ci','cd','cs'] as $field) {
            $n=$base[$field]??'';
            if ($n === '' || $n === null) {$base_clean[$field]='';continue;}
            if (!is_numeric($n) || (float)$n < 0 || (float)$n>1000000) wp_send_json_error(['message'=>'Histórico inválido.'],400);
            $base_clean[$field]=round((float)$n,4);
        }
        $rows=[];
        foreach ((isset($body['rows']) && is_array($body['rows'])) ? $body['rows'] : [] as $r) {
            if (count($rows)>=160) break;
            if (!is_array($r)) continue;
            $credits=$r['credits']??0;
            $s=$r['status']??'cursada';
            if (!in_array($s,['cursada','desistente','suspensa'],true) || !is_numeric($credits) || (float)$credits<=0 || (float)$credits>40) continue;
            $grade=$r['grade']??'';
            if ($grade!=='' && $grade!==null && (!is_numeric($grade) || (float)$grade<0 || (float)$grade>10)) continue;
            $rows[]=['name'=>sanitize_text_field(substr((string)($r['name']??''),0,140)),'credits'=>round((float)$credits,2),'grade'=>$grade===''||$grade===null?'':round((float)$grade,3),'status'=>$s,'key'=>sanitize_text_field(substr((string)($r['key']??''),0,80))];
        }
        $out=['base'=>$base_clean,'rows'=>$rows];
        update_user_meta(get_current_user_id(),self::META,$out);
        wp_send_json_success(['message'=>'Cenário salvo na sua conta.']);
    }
    private static function articles(): string {
        $items=get_posts(['post_type'=>self::CPT,'post_status'=>'publish','posts_per_page'=>100,'orderby'=>['menu_order'=>'ASC','title'=>'ASC']]);
        if (!$items) return '<p>Os artigos estão sendo preparados pela gestão do CCIA.</p>';
        $html='';
        foreach ($items as $i=>$item) {
            $course=get_post_meta($item->ID,'_ccia_guia_course',true) ?: 'ambos';
            $id='ccia-artigo-'.(int)$item->ID;
            $summary=$item->post_excerpt ?: wp_trim_words(wp_strip_all_tags($item->post_content),20);
            $html.='<details class="cg-article" data-cg-search="'.esc_attr(remove_accents($item->post_title.' '.$summary.' '.wp_strip_all_tags($item->post_content))).'" data-cg-course="'.esc_attr($course).'" id="'.esc_attr($id).'">';
            $html.='<summary><span class="cg-article-num">'.esc_html(sprintf('%02d',$i+1)).'</span><span><strong>'.esc_html($item->post_title).'</strong><small>'.esc_html($summary).'</small></span><span class="cg-chevron" aria-hidden="true">↗</span></summary>';
            $html.='<div class="cg-article-body">'.wp_kses_post(wpautop($item->post_content)).'</div></details>';
        }
        return $html;
    }
    public static function shortcode(): string {
        ob_start(); ?>
        <div class="cg" id="ccia-guia" data-url="<?php echo esc_url(self::page_url()); ?>">
          <div class="cg-top"><a href="<?php echo esc_url(home_url('/#/academico')); ?>" class="cg-back">← Voltar ao Acadêmico</a><p class="cg-crumb">CCIA <span>/</span> ACADÊMICO <span>/</span> GUIA DO ESTUDANTE</p>
          <h1>Guia do Estudante<span>.</span></h1><p class="cg-tagline">A vida acadêmica, sem complicação.</p>
          <div class="cg-controls"><label class="cg-searchbox" for="cg-search"><svg class="cg-search-icon" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="10.7" cy="10.7" r="6.7"/><path d="m15.7 15.7 5.2 5.2"/></svg><span class="cg-sr">Buscar orientações</span><input type="search" id="cg-search" placeholder="O que você precisa resolver?" autocomplete="off"></label><div class="cg-coursepick"><span>Seu curso</span><button type="button" data-cg-course-btn="bcc" class="is-active" aria-pressed="true">BCC</button><button type="button" data-cg-course-btn="bcdia" aria-pressed="false">BCDIA</button></div></div></div>
          <div class="cg-feature-grid">
            <a class="cg-feature cg-feature-id" href="#cg-id" data-cg-focus="id">
              <div class="cg-feature-copy">
                <span class="cg-kicker">FERRAMENTA INTERATIVA</span>
                <h2>Simulador de<br>IRA / ID<span>.</span></h2>
                <p>Entenda o índice e experimente cenários de notas, reprovações e desistências.</p>
                <span class="cg-cta">Acessar simulador <b aria-hidden="true">→</b></span>
              </div>
              <div class="cg-feature-art cg-art-id" aria-hidden="true">
                <svg viewBox="0 0 340 270" xmlns="http://www.w3.org/2000/svg" focusable="false">
                  <defs>
                    <linearGradient id="cg-id-bars" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#849ac4"/><stop offset="1" stop-color="#c5cfe0"/></linearGradient>
                  </defs>
                  <rect x="43" y="47" width="245" height="177" rx="19" fill="#ffffff" fill-opacity=".58" stroke="#a8b5cb" stroke-width="1.8"/>
                  <path d="M66 197 H268" stroke="#d1d8e3" stroke-width="1.5"/>
                  <rect x="75" y="160" width="35" height="37" rx="4" fill="url(#cg-id-bars)"/>
                  <rect x="122" y="141" width="35" height="56" rx="4" fill="url(#cg-id-bars)"/>
                  <rect x="169" y="117" width="35" height="80" rx="4" fill="url(#cg-id-bars)"/>
                  <rect x="216" y="94" width="35" height="103" rx="4" fill="url(#cg-id-bars)"/>
                  <path d="M92 151 140 128 187 120 234 83" fill="none" stroke="#b4132a" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/>
                  <g fill="#fff" stroke="#b4132a" stroke-width="3.5"><circle cx="92" cy="151" r="6"/><circle cx="140" cy="128" r="6"/><circle cx="187" cy="120" r="6"/><circle cx="234" cy="83" r="6"/></g>
                  <rect x="12" y="15" width="95" height="60" rx="15" fill="#fff" stroke="#c3ccdb" stroke-width="1.5"/>
                  <text x="59.5" y="55" text-anchor="middle" font-size="30" font-family="Georgia, serif" font-weight="bold" fill="#0c2242">ID</text>
                  <path d="M107 45 H131" stroke="#aab6ca" stroke-width="1.4"/>
                </svg>
              </div>
            </a>
            <a class="cg-feature cg-feature-alt" href="#cg-trilhas" data-cg-focus="trilhas">
              <div class="cg-feature-copy">
                <span class="cg-kicker">GUIA PERSONALIZADO</span>
                <h2>Estágios e<br>conclusão de curso<span>.</span></h2>
                <p>Compare caminhos de estágio, pesquisa e atividades de conclusão do seu PPC.</p>
                <span class="cg-cta">Ver orientações <b aria-hidden="true">→</b></span>
              </div>
              <div class="cg-feature-art cg-art-path" aria-hidden="true">
                <svg viewBox="0 0 340 270" xmlns="http://www.w3.org/2000/svg" focusable="false">
                  <path d="M53 215 C62 169 112 208 125 150 S187 169 211 106 S253 114 289 47" fill="none" stroke="#b2bdce" stroke-width="5" stroke-linecap="round"/>
                  <g fill="#fff" stroke="#b4132a" stroke-width="3.2"><circle cx="116" cy="171" r="9"/><circle cx="210" cy="109" r="9"/></g>
                  <g stroke="#0c2242" stroke-width="4" stroke-linecap="round" stroke-linejoin="round" fill="#fff">
                    <rect x="16" y="192" width="84" height="60" rx="7"/>
                    <path d="M46 192v-11c0-7 5-9 12-9h0c7 0 12 2 12 9v11"/>
                    <path d="M16 211c17 12 68 12 84 0"/>
                    <path d="M56 217v16" stroke="#b4132a" stroke-width="6"/>
                    <path d="M249 124h52v16h-52q-10 0-10-8t10-8Zm-9 19h60v17h-60q-10 0-10-8.5t10-8.5Z"/>
                    <path d="M286 124v15" stroke="#b4132a"/>
                    <path d="m235 49 44-19 46 19-46 19z" fill="#0c2242" stroke="#0c2242"/>
                    <path d="M263 62v24q27 19 56 0V62" fill="#fff"/>
                    <path d="M325 49v35"/>
                  </g>
                  <g fill="#b4132a"><circle cx="325" cy="85" r="4"/></g>
                </svg>
              </div>
            </a>
          </div>
          <section class="cg-panel" id="cg-id"><div class="cg-sectionhead"><span class="cg-eyebrow">CALCULADORA</span><h2>Simulador de IRA / ID<span>.</span></h2><p>O ID é um índice de desempate para inscrições em disciplinas. Resultados aqui são <strong>estimativas</strong>, não o índice oficial do SIGA.</p></div>
            <div class="cg-two"><div class="cg-input-panel"><h3>1. Dados do histórico já consolidado</h3><p>Se souber os totais acumulados, preencha-os. Caso prefira, deixe zerado e lance todas as disciplinas abaixo.</p>
             <div class="cg-fields"><label>Σ (nota × créditos cursados)<input id="cg-score" type="number" min="0" max="1000000" step="any" inputmode="decimal" placeholder="Ex.: 825"></label><label>Créditos inscritos (Ci)<input id="cg-ci" type="number" min="0" max="1000000" step="any" inputmode="decimal" placeholder="Ex.: 120"></label><label>Créditos desistentes (Cd)<input id="cg-cd" type="number" min="0" max="1000000" step="any" inputmode="decimal" placeholder="0"></label><label>Créditos suspensos/cancelados (Cs)<input id="cg-cs" type="number" min="0" max="1000000" step="any" inputmode="decimal" placeholder="0"></label></div>
             <details class="cg-help"><summary>Como funciona a fórmula?</summary><p><strong>ID = [Σ(N×Cc) ÷ ΣCi] × [2 − (2ΣCd + ΣCs) ÷ ΣCi] × 1.000</strong>. N é nota; Cc, créditos cursados; Ci, inscritos; Cd, desistentes; Cs, suspensos/cancelados. Para reproduzir o SIGA, os totais devem incluir todas as atividades que ele contabiliza.</p></details>
            </div><div class="cg-results"><span class="cg-eyebrow">RESULTADO DA SIMULAÇÃO</span><div class="cg-result-metric"><span>ID estimado</span><strong id="cg-id-result">—</strong></div><div class="cg-result-metric"><span>Créditos inscritos totais</span><strong id="cg-total-ci">—</strong></div><p id="cg-id-status" role="status" aria-live="polite">Preencha os dados ou adicione disciplinas para calcular.</p><div class="cg-result-actions"><button type="button" id="cg-save" class="cg-btn" <?php disabled(!self::can_save()); ?>>Salvar cenário</button><button type="button" class="cg-btn cg-btn-outline" id="cg-reset">Limpar</button></div><?php if (!self::can_save()): ?><p class="cg-note">Entre com uma conta institucional verificada para salvar. Você pode simular sem login.</p><?php endif; ?><p class="cg-note" id="cg-save-status" role="status" aria-live="polite"></p></div></div>
            <div class="cg-subpanel"><div class="cg-rowhead"><div><h3>2. Simule disciplinas e notas futuras</h3><p>Não adicione aqui atividades que já estejam incluídas nos totais históricos acima.</p></div><div class="cg-inline-actions"><button type="button" class="cg-btn cg-btn-outline" id="cg-import" <?php disabled(!self::can_save()); ?>>Importar da Minha Graduação</button><button type="button" class="cg-btn" id="cg-add-row">+ Disciplina</button></div></div><div id="cg-rows" class="cg-rows"></div><p id="cg-import-note" class="cg-note"></p></div>
          </section>
          <section class="cg-panel" id="cg-trilhas"><div class="cg-sectionhead"><span class="cg-eyebrow">ESTÁGIOS · TCC · PESQUISA</span><h2>Seu caminho até a conclusão<span>.</span></h2><p>Selecione seu percurso para entender as possibilidades previstas no PPC. A coordenação confirma elegibilidade, validação e pré/co-requisitos.</p></div>
            <div class="cg-trilha-tools"><label>Horas/créditos já integralizados em disciplinas <input type="number" id="cg-completed-hours" min="0" max="6000" step="15" inputmode="numeric" placeholder="Opcional, em horas"></label><div class="cg-trilha-tabs" role="group" aria-label="Objetivo"><button type="button" data-cg-path="estagio" class="is-active" aria-pressed="true">Mercado / estágio</button><button type="button" data-cg-path="pesquisa" aria-pressed="false">Pesquisa / pós</button><button type="button" data-cg-path="misto" aria-pressed="false">Combinar os dois</button></div></div>
            <div class="cg-trilha-result" id="cg-trilha-result" role="status" aria-live="polite"></div>
            <details class="cg-help"><summary>Estágio não obrigatório: o que muda?</summary><p>O estágio não obrigatório é opcional e requer Termo de Compromisso de Estágio. Não substitui automaticamente os componentes de conclusão exigidos no PPC. É possível realizar atividades profissionais e acadêmicas em paralelo quando houver compatibilidade de horários e observância das regras oficiais.</p></details>
          </section>
          <section class="cg-topics" id="cg-topicos"><div class="cg-sectionhead"><span class="cg-eyebrow">CONSULTA RÁPIDA</span><h2>Guias e procedimentos<span>.</span></h2><p>Explicações revisáveis pela equipe do CCIA, com fontes oficiais ao final dos artigos.</p></div><div class="cg-article-list"><?php echo self::articles(); ?></div><p id="cg-noresults" hidden>Nenhum assunto corresponde à sua busca.</p></section>
          <div class="cg-bottom"><div><strong>Informação com fontes e contexto.</strong><p>O regimento, o PPC da sua matriz e o SIGA prevalecem sobre estimativas e resumos.</p></div><a href="https://www.prograd.ufscar.br/pt-br/" target="_blank" rel="noopener noreferrer">Consultar a ProGrad ↗</a></div>
        </div>
        <?php return (string)ob_get_clean();
    }
}
CCIA_Guia_Do_Estudante::init();
register_activation_hook(__FILE__,['CCIA_Guia_Do_Estudante','activate']);
