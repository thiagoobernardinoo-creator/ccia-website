<?php
/**
 * CCIA — Cadernos digitais. Rascunhos privados em CPT exclusivo; copia pública
 * em ccia_material somente quando o autor decide compartilhar.
 */
if (!defined('ABSPATH')) { exit; }

final class CCIA_Anotacoes_Digitais {
    private const CPT = 'ccia_anotacao';
    private const MATERIAL = 'ccia_material';
    private const MAX_LENGTH = 60000;

    public static function init(): void {
        add_action('init', [__CLASS__, 'register_type']);
        add_action('wp_enqueue_scripts', [__CLASS__, 'assets']);
        add_action('wp_ajax_ccia_note_save', [__CLASS__, 'save']);
        add_action('wp_ajax_ccia_note_load', [__CLASS__, 'load']);
        add_action('transition_post_status', [__CLASS__, 'mark_hidden_by_moderation'], 10, 3);
        add_action('before_delete_post', [__CLASS__, 'mark_deleted_by_moderation']);
    }

    /** Anotações ocultadas pela equipe não podem ser republicadas pelo autor. */
    public static function mark_hidden_by_moderation(string $new, string $old, WP_Post $post): void {
        if ($post->post_type !== self::MATERIAL) { return; }
        $action = isset($_POST['action']) && is_string($_POST['action']) ? sanitize_key(wp_unslash($_POST['action'])) : '';
        if (!in_array($action, ['ccia_moderar_material', 'ccia_revisar_denuncia'], true)) { return; }
        $source = (int) get_post_meta($post->ID, '_ccia_note_source', true);
        if ($source <= 0) { return; }
        if ($old === 'publish' && $new === 'draft') {
            update_post_meta($source, '_ccia_note_blocked', '1');
        } elseif ($old === 'draft' && $new === 'publish' && $action === 'ccia_moderar_material') {
            // Apenas a moderação pode restaurar uma anotação bloqueada.
            delete_post_meta($source, '_ccia_note_blocked');
        }
    }

    public static function mark_deleted_by_moderation(int $post_id): void {
        $post = get_post($post_id);
        if (!$post || $post->post_type !== self::MATERIAL) { return; }
        $source = (int) get_post_meta($post_id, '_ccia_note_source', true);
        if ($source > 0) { update_post_meta($source, '_ccia_note_blocked', '1'); }
    }

    public static function register_type(): void {
        register_post_type(self::CPT, [
            'labels' => ['name' => 'Cadernos pessoais CCIA'],
            'public' => false, 'publicly_queryable' => false, 'show_ui' => false,
            'show_in_rest' => false, 'exclude_from_search' => true, 'rewrite' => false,
            'supports' => ['title', 'author', 'editor'],
        ]);
    }

    private static function allowed(): bool {
        if (!is_user_logged_in()) { return false; }
        if (current_user_can('manage_options') || current_user_can('ccia_moderar_materiais')) { return true; }
        $user = wp_get_current_user();
        if (!in_array('ccia_estudante', (array) $user->roles, true)) { return false; }
        $parts = explode('@', strtolower((string) $user->user_email));
        return count($parts) === 2 && $parts[1] === 'estudante.ufscar.br'
            && get_user_meta($user->ID, '_ccia_email_verificado', true) === '1';
    }

    public static function assets(): void {
        // Pequenos arquivos independentes: não modificam o JavaScript das ferramentas existentes.
        $base = plugin_dir_url(dirname(__DIR__) . '/ccia-portal-do-estudante.php');
        wp_enqueue_style('ccia-anotacoes', $base . 'assets/anotacoes.css', ['ccia-materiais'], '1.2.0');
        wp_enqueue_script('ccia-anotacoes', $base . 'assets/anotacoes.js', [], '1.2.0', true);
        wp_localize_script('ccia-anotacoes', 'CCIA_NOTES', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('ccia_anotacoes'),
        ]);
    }

    private static function clean_html(string $raw): string {
        // Sem imagens remotas nem scripts. Conteúdo rico básico, links e blocos de código.
        $tags = [
            'p' => [], 'div' => [], 'br' => [], 'strong' => [], 'b' => [],
            'em' => [], 'i' => [], 'u' => [], 'h2' => [], 'h3' => [], 'h4' => [],
            'ul' => [], 'ol' => [], 'li' => [], 'blockquote' => [],
            'pre' => [], 'code' => [], 'hr' => [],
            'a' => ['href' => true, 'title' => true, 'rel' => true],
        ];
        return trim(wp_kses($raw, $tags, ['http', 'https', 'mailto']));
    }

    private static function normalize(string $name): string {
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? $name);
        return strtolower(remove_accents($name));
    }

    private static function note_post(int $id): ?WP_Post {
        $note = $id ? get_post($id) : null;
        return ($note instanceof WP_Post && $note->post_type === self::CPT
            && (int) $note->post_author === get_current_user_id() && $note->post_status === 'draft') ? $note : null;
    }

    private static function published_copy(int $note_id): ?WP_Post {
        $copy_id = (int) get_post_meta($note_id, '_ccia_note_material_id', true);
        $copy = $copy_id ? get_post($copy_id) : null;
        if (!$copy || $copy->post_type !== self::MATERIAL ||
            (int) $copy->post_author !== get_current_user_id() ||
            (int) get_post_meta($copy_id, '_ccia_note_source', true) !== $note_id ||
            get_post_meta($copy_id, '_ccia_mat_kind', true) !== 'anotacao') { return null; }
        return $copy;
    }

    private static function input(string $key): string {
        return isset($_POST[$key]) && is_string($_POST[$key]) ? wp_unslash($_POST[$key]) : '';
    }

    private static function string_size(string $value): int {
        return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
    }

    private static function authorize_request(): void {
        if (!self::allowed() || !check_ajax_referer('ccia_anotacoes', 'nonce', false)) {
            wp_send_json_error(['message' => 'Acesso não autorizado. Entre novamente na sua conta.'], 403);
        }
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            wp_send_json_error(['message' => 'Método inválido.'], 405);
        }
    }

    public static function save(): void {
        self::authorize_request();
        $action = sanitize_key(self::input('mode'));
        if (!in_array($action, ['draft', 'publish', 'private'], true)) {
            wp_send_json_error(['message' => 'Ação não reconhecida.'], 400);
        }
        $id = absint(self::input('id'));
        $note = $id ? self::note_post($id) : null;
        if ($id && !$note) { wp_send_json_error(['message' => 'Caderno não encontrado ou sem permissão.'], 404); }
        if ($action === 'private' && !$note) { wp_send_json_error(['message' => 'Caderno indisponível.'], 404); }
        $title = trim(sanitize_text_field(self::input('title')));
        $subject = self::normalize(sanitize_text_field(self::input('subject')));
        $raw = self::input('content');
        if (strlen($raw) > 150000 || self::string_size($raw) > self::MAX_LENGTH || self::string_size($title) > 140) {
            wp_send_json_error(['message' => 'Limite de tamanho excedido.'], 400);
        }
        $html = self::clean_html($raw);
        $catalog = CCIA_Biblioteca_Colaborativa::subject_catalog_for_notes();
        $name = isset($catalog[$subject]) ? (string) $catalog[$subject]['name'] : '';
        if ($action === 'publish') {
            if ($note && get_post_meta($note->ID, '_ccia_note_blocked', true) === '1') {
                wp_send_json_error(['message' => 'Esta publicação foi retirada pela moderação. Contate o CCIA para solicitar revisão.'], 403);
            }
            if (!$name || !$title || !trim(wp_strip_all_tags($html)) || self::input('consent') !== '1') {
                wp_send_json_error(['message' => 'Informe título, disciplina, conteúdo e confirme a autorização de compartilhamento.'], 400);
            }
        }
        if (!$note) {
            $existing = get_posts([
                'post_type' => self::CPT, 'post_status' => 'draft', 'author' => get_current_user_id(),
                'fields' => 'ids', 'numberposts' => 1, 'offset' => 100,
            ]);
            if ($existing) { wp_send_json_error(['message' => 'Limite de 100 cadernos pessoais por conta.'], 429); }
            $id = wp_insert_post([
                'post_type' => self::CPT, 'post_status' => 'draft', 'post_author' => get_current_user_id(),
                'post_title' => $title ?: 'Sem título', 'post_content' => $html,
            ], true);
            if (is_wp_error($id) || !$id) { wp_send_json_error(['message' => 'Falha ao criar caderno.'], 500); }
        } else {
            $result = wp_update_post([
                'ID' => $id, 'post_title' => $title ?: 'Sem título', 'post_content' => $html,
            ], true);
            if (is_wp_error($result) || !$result) { wp_send_json_error(['message' => 'Falha ao salvar o rascunho.'], 500); }
        }
        update_post_meta($id, '_ccia_note_subject', $subject);
        update_post_meta($id, '_ccia_note_subject_name', $name);

        if ($action === 'private') {
            $copy = self::published_copy($id);
            if ($copy && $copy->post_status === 'publish') {
                $ok = wp_update_post(['ID' => $copy->ID, 'post_status' => 'draft'], true);
                if (is_wp_error($ok) || !$ok) { wp_send_json_error(['message' => 'Não foi possível retirar da biblioteca.'], 500); }
            }
        }
        if ($action === 'publish') {
            $copy = self::published_copy($id);
            $payload = [
                'post_type' => self::MATERIAL, 'post_author' => get_current_user_id(),
                'post_status' => 'publish', 'post_title' => $title, 'post_content' => $html,
            ];
            if ($copy) {
                $payload['ID'] = $copy->ID;
                $copy_id = wp_update_post($payload, true);
            } else {
                $copy_id = wp_insert_post($payload, true);
            }
            if (is_wp_error($copy_id) || !$copy_id) {
                wp_send_json_error(['message' => 'Rascunho salvo, mas houve falha na publicação.'], 500);
            }
            update_post_meta($copy_id, '_ccia_mat_kind', 'anotacao');
            update_post_meta($copy_id, '_ccia_mat_type', 'anotacao');
            update_post_meta($copy_id, '_ccia_mat_subject', $subject);
            update_post_meta($copy_id, '_ccia_mat_subject_name', $name);
            update_post_meta($copy_id, '_ccia_note_source', $id);
            update_post_meta($id, '_ccia_note_material_id', $copy_id);
        }
        $copy = self::published_copy($id);
        wp_send_json_success([
            'id' => (int) $id,
            'published' => $copy && $copy->post_status === 'publish',
            'blocked' => get_post_meta($id, '_ccia_note_blocked', true) === '1',
            'message' => $action === 'publish' ? 'Anotação compartilhada com a comunidade.' :
                ($action === 'private' ? 'Anotação retirada da biblioteca; seu caderno continua privado.' : 'Rascunho salvo.'),
        ]);
    }

    public static function load(): void {
        self::authorize_request();
        $id = absint(self::input('id'));
        $type = sanitize_key(self::input('type'));
        if ($type === 'public') {
            $copy = get_post($id);
            if (!$copy || $copy->post_type !== self::MATERIAL || $copy->post_status !== 'publish' ||
                get_post_meta($id, '_ccia_mat_kind', true) !== 'anotacao') {
                wp_send_json_error(['message' => 'Esta anotação não está disponível.'], 404);
            }
            wp_send_json_success([
                'id' => $id, 'title' => $copy->post_title,
                'content' => self::clean_html((string) $copy->post_content),
                'subject' => (string) get_post_meta($id, '_ccia_mat_subject_name', true),
            ]);
        }
        $note = self::note_post($id);
        if (!$note) { wp_send_json_error(['message' => 'Rascunho privado indisponível.'], 404); }
        $copy = self::published_copy($id);
        wp_send_json_success([
            'id' => $note->ID, 'title' => $note->post_title === 'Sem título' ? '' : $note->post_title,
            'content' => self::clean_html((string) $note->post_content),
            'subject' => (string) get_post_meta($id, '_ccia_note_subject_name', true),
            'published' => $copy && $copy->post_status === 'publish',
            'blocked' => get_post_meta($id, '_ccia_note_blocked', true) === '1',
        ]);
    }

    public static function render_panel(array $catalog): string {
        if (!self::allowed()) { return ''; }
        $mine = get_posts([
            'post_type' => self::CPT, 'post_status' => 'draft', 'author' => get_current_user_id(),
            'posts_per_page' => 40, 'orderby' => 'modified', 'order' => 'DESC',
        ]);
        ob_start(); ?>
        <section class="ccia-note-panel" aria-label="Meus cadernos digitais" id="ccia-cadernos">
            <div class="ccia-note-head"><div>
                <strong>Meus cadernos digitais</strong>
                <p>Escreva em particular. Compartilhe uma anotação somente quando quiser.</p>
            </div><button type="button" class="ccia-mat-button" data-note-new>+ Nova anotação</button></div>
            <?php if ($mine): ?>
            <div class="ccia-note-my-list">
                <?php foreach ($mine as $note):
                    $copy = self::published_copy((int) $note->ID);
                    $shared = $copy && $copy->post_status === 'publish';
                    $blocked = get_post_meta($note->ID, '_ccia_note_blocked', true) === '1'; ?>
                    <button type="button" class="ccia-note-mini" data-note-edit="<?php echo esc_attr((string) $note->ID); ?>">
                        <span><strong><?php echo esc_html($note->post_title); ?></strong><small><?php echo esc_html((string) get_post_meta($note->ID, '_ccia_note_subject_name', true)); ?></small></span>
                        <span class="ccia-note-status <?php echo $shared ? 'is-shared' : ''; ?>"><?php echo $blocked ? 'Retirada pelo CCIA' : ($shared ? 'Compartilhada' : 'Privada'); ?></span>
                    </button>
                <?php endforeach; ?>
            </div>
            <?php else: ?><p class="ccia-note-empty">Você ainda não criou anotações. Comece um caderno para qualquer disciplina.</p><?php endif; ?>
        </section>
        <dialog class="ccia-mat-dialog ccia-note-editor-dialog" data-note-dialog aria-label="Editor de anotações digitais">
            <div class="ccia-note-editor" data-note-editor>
                <div class="ccia-mat-dialog-title"><div><span class="ccia-mat-eyebrow">CADERNO DIGITAL · CCIA</span><h3>Minha anotação</h3></div><button type="button" data-note-close aria-label="Fechar editor">×</button></div>
                <div class="ccia-note-form-grid">
                    <label>Título <input data-note-title type="text" maxlength="140" placeholder="Ex.: Árvores B+ e índices"></label>
                    <label>Disciplina <input data-note-subject type="search" list="ccia-mat-subjects" placeholder="Pesquisar disciplina"></label>
                </div>
                <div class="ccia-note-toolbar" role="toolbar" aria-label="Formatação das anotações">
                    <button type="button" data-note-format="bold" aria-label="Negrito"><strong>B</strong></button>
                    <button type="button" data-note-format="italic" aria-label="Itálico"><em>I</em></button>
                    <button type="button" data-note-format="h3">Título</button>
                    <button type="button" data-note-format="ul">• Lista</button>
                    <button type="button" data-note-format="ol">1. Lista</button>
                    <button type="button" data-note-format="code">Código</button>
                    <button type="button" data-note-format="link">Link</button>
                </div>
                <div class="ccia-note-canvas" data-note-content contenteditable="true" role="textbox" aria-multiline="true" aria-label="Texto da anotação" data-placeholder="Comece a escrever suas anotações..."></div>
                <div class="ccia-note-progress"><span data-note-status role="status">Rascunho privado</span><small>As alterações são salvas automaticamente. Feche somente depois da confirmação.</small></div>
                <label class="ccia-note-consent"><input type="checkbox" data-note-consent> Confirmo que posso compartilhar este conteúdo e que removi dados pessoais de terceiros.</label>
                <div class="ccia-note-actions">
                    <button type="button" class="ccia-mat-secondary" data-note-private hidden>Retirar da biblioteca</button>
                    <span class="ccia-note-spacer"></span>
                    <button type="button" class="ccia-mat-secondary" data-note-save>Salvar rascunho</button>
                    <button type="button" class="ccia-mat-button" data-note-publish>Compartilhar anotação</button>
                </div>
                <p class="ccia-mat-note">Nesta versão: texto formatado, listas, código e links. Imagens e fórmulas renderizadas serão adicionadas em uma próxima etapa.</p>
            </div>
        </dialog>
        <dialog class="ccia-mat-dialog ccia-note-reader-dialog" data-note-reader-dialog aria-label="Ler anotação publicada">
            <div class="ccia-note-reader"><div class="ccia-mat-dialog-title"><div><span class="ccia-mat-eyebrow" data-note-reader-subject>ANOTAÇÃO · CCIA</span><h3 data-note-reader-title>Anotação</h3></div><button type="button" data-note-reader-close aria-label="Fechar">×</button></div>
            <div class="ccia-note-reader-content" data-note-reader-content></div></div>
        </dialog>
        <?php return (string) ob_get_clean();
    }
}
