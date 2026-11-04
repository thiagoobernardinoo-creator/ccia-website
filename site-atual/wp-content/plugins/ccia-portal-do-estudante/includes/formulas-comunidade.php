<?php
/** CCIA - Biblioteca de fórmulas por disciplina, revisada pela equipe. Dados pessoais de notas permanecem no user_meta. */
if (!defined('ABSPATH')) { exit; }
final class CCIA_Formulas_Comunidade {
    private const NONCE = 'ccia_calculadora_notas_v1';
    private const MODEL = 'ccia_formula_model';
    private const SUGGESTION = 'ccia_formula_sug';
    private const REPORT = 'ccia_formula_report';
    private const SEMESTER = '_ccia_meu_semestre_v1';

    public static function init(): void {
        add_action('init', [__CLASS__, 'register']);
        add_action('wp_ajax_ccia_formula_consultar', [__CLASS__, 'consult']);
        add_action('wp_ajax_ccia_formula_sugerir', [__CLASS__, 'suggest']);
        add_action('wp_ajax_ccia_formula_reportar', [__CLASS__, 'report']);
        add_action('admin_menu', [__CLASS__, 'admin_menu'], 35);
        add_action('admin_post_ccia_formula_moderar', [__CLASS__, 'moderate']);
    }
    public static function register(): void {
        foreach ([self::MODEL, self::SUGGESTION, self::REPORT] as $type) {
            register_post_type($type, [
                'public'=>false, 'publicly_queryable'=>false, 'show_in_rest'=>false,
                'show_ui'=>false, 'exclude_from_search'=>true,
                'supports'=>['title','editor','author'], 'rewrite'=>false,
            ]);
        }
    }
    private static function permitted(): bool {
        if (!is_user_logged_in()) { return false; }
        if (current_user_can('manage_options')) { return true; }
        $user = wp_get_current_user();
        return in_array('ccia_estudante', (array)$user->roles, true)
            && get_user_meta($user->ID, '_ccia_email_verificado', true) === '1';
    }
    private static function manager(): bool {
        return current_user_can('manage_options') || current_user_can('ccia_gerir_banco');
    }
    private static function error(string $message, int $code=400): void {
        wp_send_json_error(['message'=>$message], $code);
    }
    private static function context(bool $require_enrolled=true): array {
        if (!self::permitted() || !check_ajax_referer(self::NONCE, 'nonce', false)) {
            self::error('Acesse sua conta institucional e atualize a página.', 403);
        }
        $period = isset($_POST['period']) && is_string($_POST['period']) ? sanitize_text_field(wp_unslash($_POST['period'])) : '';
        $course = isset($_POST['course']) && is_string($_POST['course']) ? sanitize_key(wp_unslash($_POST['course'])) : '';
        $kind = isset($_POST['kind']) && is_string($_POST['kind']) ? sanitize_key(wp_unslash($_POST['kind'])) : '';
        $id = isset($_POST['id']) && is_string($_POST['id']) ? sanitize_key(wp_unslash($_POST['id'])) : '';
        if (!preg_match('/\A20\d{2}-[12]\z/D', $period)
            || !in_array($course, ['bcc','bcdia'], true)
            || !in_array($kind, ['fixed','options'], true) || $id === '') {
            self::error('Disciplina ou período inválido.');
        }
        $catalog = CCIA_Progresso_Academico::evaluation_catalog($course);
        if (!isset($catalog[$kind][$id])) { self::error('Disciplina não encontrada no currículo.'); }
        if ($require_enrolled && !current_user_can('manage_options')) {
            $saved = get_user_meta(get_current_user_id(), self::SEMESTER, true);
            if (!is_array($saved) || empty($saved[$period][$course][$kind][$id])) {
                self::error('Adicione a disciplina em Meu semestre para contribuir.', 403);
            }
        }
        $row = $catalog[$kind][$id];
        $name = is_array($row) && !empty($row['name']) ? sanitize_text_field($row['name']) : $id;
        return compact('period','course','kind','id','name');
    }
    private static function current(array $ctx): int {
        $ids = get_posts([
            'post_type'=>self::MODEL, 'post_status'=>'publish', 'fields'=>'ids', 'numberposts'=>1,
            'orderby'=>'date ID', 'order'=>'DESC', 'no_found_rows'=>true,
            'meta_query'=>['relation'=>'AND',
                ['key'=>'_ccia_course','value'=>$ctx['course']],
                ['key'=>'_ccia_kind','value'=>$ctx['kind']],
                ['key'=>'_ccia_discipline','value'=>$ctx['id']],
            ],
        ]);
        return $ids ? (int)$ids[0] : 0;
    }
    private static function check_formula($raw): string {
        if (!is_string($raw)) { self::error('Fórmula inválida.'); }
        $formula = trim(str_replace(["\r\n", "\r"], "\n", $raw));
        if ($formula === '' || strlen($formula) > 2400
            || !preg_match('/\A[A-Za-z0-9_.,+*\/()<>=!\- \t\n;]+\z/D', $formula)) {
            self::error('Use uma fórmula válida de até 2400 caracteres.');
        }
        $lines = preg_split('/[\n;]+/', $formula);
        if (count($lines)>18) { self::error('Use no máximo 18 linhas.'); }
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line !== '' && !preg_match('/\A[A-Za-z][A-Za-z0-9_]{0,19}\s*=\s*\S.*\z/D', $line)) {
                self::error('Cada linha precisa de uma definição, como NF = (P1 + P2) / 2.');
            }
        }
        return $formula;
    }
    public static function consult(): void {
        $ctx=self::context(false);
        $id=self::current($ctx);
        if (!$id) { wp_send_json_success(['available'=>false]); }
        wp_send_json_success([
            'available'=>true, 'modelId'=>$id,
            'formula'=>(string)get_post_meta($id,'_ccia_formula',true),
            'period'=>(string)get_post_meta($id,'_ccia_period',true),
            'professor'=>(string)get_post_meta($id,'_ccia_professor',true),
            'version'=>(int)get_post_meta($id,'_ccia_version',true),
        ]);
    }
    private static function pending_exists(int $uid, array $ctx): bool {
        $ids=get_posts([
            'post_type'=>self::SUGGESTION, 'post_status'=>'pending', 'fields'=>'ids', 'numberposts'=>1,
            'author'=>$uid, 'no_found_rows'=>true,
            'meta_query'=>['relation'=>'AND',
                ['key'=>'_ccia_course','value'=>$ctx['course']],
                ['key'=>'_ccia_kind','value'=>$ctx['kind']],
                ['key'=>'_ccia_discipline','value'=>$ctx['id']],
            ],
        ]);
        return (bool)$ids;
    }
    public static function suggest(): void {
        $ctx=self::context();
        $uid=get_current_user_id();
        if (self::pending_exists($uid,$ctx)) { self::error('Você já tem uma sugestão em análise para esta disciplina.', 409); }
        $formula=self::check_formula(isset($_POST['formula']) ? wp_unslash($_POST['formula']) : '');
        $active=self::current($ctx);
        if ($active && $formula === (string)get_post_meta($active,'_ccia_formula',true)) {
            self::error('Esta fórmula já está publicada para a disciplina.', 409);
        }
        $count=(int)get_transient('ccia_formula_limit_'.$uid);
        if ($count >= 4) { self::error('Limite diário de sugestões atingido. Tente novamente amanhã.', 429); }
        $professor=CCIA_Meu_Semestre::professor_for($uid,$ctx['period'],$ctx['course'],$ctx['kind'],$ctx['id']);
        $post_id=wp_insert_post([
            'post_type'=>self::SUGGESTION,'post_status'=>'pending','post_author'=>$uid,
            'post_title'=>sprintf('%s | %s | %s',strtoupper($ctx['course']),$ctx['name'],$ctx['period']),
            'post_content'=>'Proposta de fórmula compartilhada (moderação necessária).',
        ],true);
        if (is_wp_error($post_id) || !$post_id) { self::error('Não foi possível enviar a sugestão.', 500); }
        foreach (['_ccia_course'=>$ctx['course'],'_ccia_kind'=>$ctx['kind'],'_ccia_discipline'=>$ctx['id'],
            '_ccia_discipline_name'=>$ctx['name'],'_ccia_period'=>$ctx['period'],
            '_ccia_professor'=>$professor,'_ccia_formula'=>$formula,'_ccia_original'=>$active] as $key=>$value) {
            update_post_meta($post_id,$key,$value);
        }
        set_transient('ccia_formula_limit_'.$uid,$count+1,DAY_IN_SECONDS);
        wp_send_json_success(['message'=>'Sugestão enviada ao CCIA para conferência. Os 15 BitSão são concedidos apenas após aprovação de uma contribuição elegível.']);
    }
    public static function report(): void {
        $ctx=self::context();
        $uid=get_current_user_id();
        $active=self::current($ctx);
        if (!$active) { self::error('Ainda não há fórmula pública para reportar.', 404); }
        $reason=isset($_POST['reason']) && is_string($_POST['reason']) ? sanitize_textarea_field(wp_unslash($_POST['reason'])) : '';
        if (strlen(trim($reason)) < 8 || strlen($reason) > 1000) { self::error('Descreva o problema em 8 a 1000 caracteres.'); }
        $key='ccia_formula_report_'.$uid.'_'.$active;
        if (get_transient($key)) { self::error('Sua denúncia desta fórmula já foi recebida.', 409); }
        $post_id=wp_insert_post([
            'post_type'=>self::REPORT,'post_status'=>'pending','post_author'=>$uid,
            'post_title'=>'Relato sobre fórmula #'.$active.' — '.$ctx['name'],
            'post_content'=>$reason,
        ],true);
        if (is_wp_error($post_id) || !$post_id) { self::error('Não foi possível registrar o relato.',500); }
        update_post_meta($post_id,'_ccia_model_id',$active);
        set_transient($key,1,MONTH_IN_SECONDS);
        wp_send_json_success(['message'=>'Relato encaminhado à equipe para revisão. A fórmula permanece ativa até decisão da moderação.']);
    }
    public static function admin_menu(): void {
        if (!self::manager()) { return; }
        // Aparece junto do Banco CCIA, quando disponível.
        $parent=class_exists('CCIA_Pesquisa_Banco') ? 'ccia-banco' : 'tools.php';
        add_submenu_page($parent,'Fórmulas compartilhadas','Fórmulas de Notas',
            self::manager_cap(), 'ccia-formulas', [__CLASS__,'admin_page']);
    }
    private static function manager_cap(): string {
        return current_user_can('manage_options') ? 'manage_options' : 'ccia_gerir_banco';
    }
    private static function post_value(int $post_id,string $key): string {
        return (string)get_post_meta($post_id,'_ccia_'.$key,true);
    }
    public static function admin_page(): void {
        if (!self::manager()) { wp_die('Acesso restrito.',403); }
        $suggestions=get_posts(['post_type'=>self::SUGGESTION,'post_status'=>'pending','numberposts'=>100,'orderby'=>'date','order'=>'DESC']);
        $reports=get_posts(['post_type'=>self::REPORT,'post_status'=>'pending','numberposts'=>100,'orderby'=>'date','order'=>'DESC']);
        $msg=isset($_GET['ccia_formula_result']) ? sanitize_key(wp_unslash($_GET['ccia_formula_result'])) : '';
        echo '<div class="wrap"><h1>CCIA · Fórmulas de notas</h1><p>Uma fórmula compartilhada ativa por disciplina; fórmulas individuais e notas dos estudantes permanecem privadas. Confira a regra de avaliação antes de aprovar. Novas versões substituem apenas o modelo compartilhado, não os dados pessoais.</p>';
        if ($msg) { echo '<div class="notice notice-info"><p>'.esc_html(['approved'=>'Proposta processada.','rejected'=>'Registro encerrado.','credit_pending'=>'Fórmula publicada, mas o crédito do BitSão não foi registrado. Confira o Banco CCIA antes de tentar um lançamento manual.','error'=>'Não foi possível concluir a operação.'][$msg] ?? 'Operação concluída.').'</p></div>'; }
        echo '<h2>Sugestões aguardando análise</h2>';
        if (!$suggestions) { echo '<p>Nenhuma sugestão pendente.</p>'; }
        foreach ($suggestions as $item) {
            $id=(int)$item->ID; $author=get_userdata((int)$item->post_author);
            $formula=self::post_value($id,'formula');
            echo '<div class="postbox" style="padding:16px;max-width:850px"><h3>'.esc_html($item->post_title).'</h3><p>Enviado por: '.esc_html($author ? $author->user_email : 'Usuário indisponível').' · Professor informado: '.esc_html(self::post_value($id,'professor') ?: 'Não informado').'</p>';
            echo '<pre style="white-space:pre-wrap;overflow:auto;background:#f5f7fa;padding:12px;border:1px solid #d9e0e9">'.esc_html($formula).'</pre>';
            echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
            wp_nonce_field('ccia_formula_moderar_'.$id);
            echo '<input type="hidden" name="action" value="ccia_formula_moderar"><input type="hidden" name="id" value="'.esc_attr($id).'">';
            echo '<p><label><input type="checkbox" name="recompensar" value="1" '.checked(!self::current(['course'=>self::post_value($id,'course'),'kind'=>self::post_value($id,'kind'),'id'=>self::post_value($id,'discipline')]),true,false).'> Conceder 15 BitSão por contribuição original e válida (desmarque para correção sem recompensa)</label></p>';
            echo '<button class="button button-primary" name="decisao" value="aprovar">Aprovar e publicar</button> <button class="button" name="decisao" value="rejeitar">Rejeitar</button></form></div>';
        }
        echo '<h2>Relatos aguardando análise</h2>';
        if (!$reports) { echo '<p>Nenhum relato pendente.</p>'; }
        foreach ($reports as $item) {
            $id=(int)$item->ID;echo '<div class="postbox" style="padding:14px;max-width:850px"><p><b>Fórmula #'.esc_html(self::post_value($id,'model_id')).'</b> — '.esc_html($item->post_title).'</p><p>'.esc_html($item->post_content).'</p>';
            echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';wp_nonce_field('ccia_formula_moderar_'.$id);
            echo '<input type="hidden" name="action" value="ccia_formula_moderar"><input type="hidden" name="id" value="'.esc_attr($id).'"><button class="button" name="decisao" value="encerrar">Marcar como analisado</button></form></div>';
        }
        echo '</div>';
    }
    public static function moderate(): void {
        if (!self::manager()) { wp_die('Acesso restrito.',403); }
        $id=isset($_POST['id'])?absint($_POST['id']):0;
        check_admin_referer('ccia_formula_moderar_'.$id);
        $post=get_post($id);
        $decision=isset($_POST['decisao'])?sanitize_key(wp_unslash($_POST['decisao'])):'';
        $ok=$post && $post->post_status==='pending' && in_array($post->post_type,[self::SUGGESTION,self::REPORT],true);
        if (!$ok) { self::redirect('error'); }
        if ($post->post_type===self::REPORT) {
            if ($decision!=='encerrar') { self::redirect('error'); }
            wp_update_post(['ID'=>$id,'post_status'=>'draft']); self::redirect('rejected');
        }
        if ($decision==='rejeitar') {
            wp_update_post(['ID'=>$id,'post_status'=>'draft']); self::redirect('rejected');
        }
        if ($decision!=='aprovar') { self::redirect('error'); }
        $ctx=['course'=>self::post_value($id,'course'),'kind'=>self::post_value($id,'kind'),
            'id'=>self::post_value($id,'discipline')];
        $formula=self::post_value($id,'formula');
        if (!$formula) { self::redirect('error'); }
        $current=self::current($ctx);
        if ($current && $formula===(string)get_post_meta($current,'_ccia_formula',true)) {
            wp_update_post(['ID'=>$id,'post_status'=>'draft']); self::redirect('rejected');
        }
        $model_id=wp_insert_post([
            'post_type'=>self::MODEL, 'post_status'=>'draft',
            'post_title'=>$post->post_title,'post_author'=>$post->post_author,
            'post_content'=>'Fórmula validada e publicada pela equipe CCIA.',
        ],true);
        if (is_wp_error($model_id) || !$model_id) { self::redirect('error'); }
        foreach (['course','kind','discipline','discipline_name','period','professor','formula'] as $key) {
            update_post_meta($model_id,'_ccia_'.$key,self::post_value($id,$key));
        }
        update_post_meta($model_id,'_ccia_version',$current ? ((int)get_post_meta($current,'_ccia_version',true)+1) : 1);
        update_post_meta($model_id,'_ccia_previous',$current);
        if ($current) { wp_update_post(['ID'=>$current,'post_status'=>'draft']); }
        $published=wp_update_post(['ID'=>$model_id,'post_status'=>'publish'],true);
        if (is_wp_error($published)) {
            if ($current) { wp_update_post(['ID'=>$current,'post_status'=>'publish']); }
            self::redirect('error');
        }
        wp_update_post(['ID'=>$id,'post_status'=>'draft']);
        // Somente a equipe decide se a proposta merece os 15 BitSão.
        if (!empty($_POST['recompensar'])) {
            $credited=function_exists('ccia_banco_creditar_bitsao')
                ? ccia_banco_creditar_bitsao('formula_aprovada',(int)$post->post_author,'form-'.$id) : false;
            update_post_meta($id,'_ccia_bitsao_credited',$credited ? '1' : '0');
            if (!$credited) { self::redirect('credit_pending'); }
        }
        self::redirect('approved');
    }
    private static function redirect(string $status): void {
        wp_safe_redirect(add_query_arg('ccia_formula_result',$status,admin_url('admin.php?page=ccia-formulas')));
        exit;
    }
}
