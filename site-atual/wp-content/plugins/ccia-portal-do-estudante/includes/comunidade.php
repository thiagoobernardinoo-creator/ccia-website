<?php
/** CCIA — Perfis pseudônimos, monitores verificados e interação em materiais. */
if (!defined('ABSPATH')) { exit; }

final class CCIA_Comunidade_Materiais {
    private const MAX_COMMENT = 750;
    private const MONITOR_META = '_ccia_monitorias';
    private const ALIAS_META = '_ccia_colaborador_alias';
    private const TOKEN_META = '_ccia_colaborador_token';
    private const AVATAR_ANIMAL = '_ccia_avatar_animal';
    private const AVATAR_COR = '_ccia_avatar_cor';
    private const AVATAR_FOTO = '_ccia_avatar_foto';
    private const AVATAR_TIPO = '_ccia_avatar_tipo';

    public static function init(): void {
        add_action('wp_ajax_ccia_voto_material', [__CLASS__, 'vote']);
        add_action('wp_ajax_ccia_carregar_discussao', [__CLASS__, 'load_discussion']);
        add_action('admin_post_ccia_comentar_material', [__CLASS__, 'comment']);
        add_action('admin_post_ccia_denunciar_comentario', [__CLASS__, 'report_comment']);
        add_action('admin_post_ccia_moderar_comentario', [__CLASS__, 'moderate_comment']);
        add_action('admin_post_ccia_gerenciar_monitor', [__CLASS__, 'manage_monitor']);
        add_action('admin_post_ccia_editar_perfil', [__CLASS__, 'save_profile']);
        add_action('admin_menu', [__CLASS__, 'admin_pages'], 20);
        add_action('wp_enqueue_scripts', [__CLASS__, 'assets']);
    }

    public static function assets(): void {
        $base = plugin_dir_url(dirname(__DIR__) . '/ccia-portal-do-estudante.php');
        wp_enqueue_style('ccia-comunidade', $base . 'assets/comunidade.css', ['ccia-materiais'], '1.4.1');
        wp_enqueue_script('ccia-comunidade', $base . 'assets/comunidade.js', [], '1.4.1', true);
        wp_localize_script('ccia-comunidade', 'CCIA_COMUNIDADE', ['ajax' => admin_url('admin-ajax.php')]);
    }

    /** 24 bases únicas, cores apenas no fundo circular — 288 combinações sem imagens duplicadas. */
    private static function animals(): array {
        return [
            'capivara'=>'Capivara','coruja'=>'Coruja','raposa'=>'Raposa','lobo-guara'=>'Lobo-guará',
            'onca'=>'Onça','lontra'=>'Lontra','quati'=>'Quati','tamandua'=>'Tamanduá',
            'arara'=>'Arara','tucano'=>'Tucano','gato-do-mato'=>'Gato-do-mato','jaguatirica'=>'Jaguatirica',
            'cervo'=>'Cervo','falcao'=>'Falcão','pinguim'=>'Pinguim','coala'=>'Coala',
            'panda'=>'Panda','guaxinim'=>'Guaxinim','coelho'=>'Coelho','esquilo'=>'Esquilo',
            'tartaruga'=>'Tartaruga','polvo'=>'Polvo','galo'=>'Galo','bufalo'=>'Búfalo'
        ];
    }
    private static function colors(): array {
        return [
            'azul'=>['Azul','#d8e7fa'],'vermelho'=>['Vermelho','#f9dfe2'],
            'dourado'=>['Dourado','#f4e5b8'],'verde'=>['Verde','#daf0e5'],
            'roxo'=>['Roxo','#eae0f8'],'laranja'=>['Laranja','#ffe7d3'],
            'cinza'=>['Cinza','#e8ebf0'],'preto'=>['Preto','#ced4dd'],
            'branco'=>['Branco','#fffdf5'],'turquesa'=>['Turquesa','#d6f3f2'],
            'bordo'=>['Bordô','#efdae4'],'indigo'=>['Índigo','#dfe1fb']
        ];
    }
    private static function choice(int $uid): array {
        $animal = (string) get_user_meta($uid, self::AVATAR_ANIMAL, true);
        $color = (string) get_user_meta($uid, self::AVATAR_COR, true);
        $alias = self::alias($uid);
        if (!isset(self::animals()[$animal])) {
            foreach (self::animals() as $key => $name) {
                if (str_starts_with(strtolower(remove_accents($alias)), strtolower(remove_accents($name)) . ' ')) { $animal=$key; break; }
            }
        }
        if (!isset(self::animals()[$animal])) { $animal='capivara'; }
        if (!isset(self::colors()[$color])) { $color='azul'; }
        return [$animal, $color];
    }
    private static function photo_url(int $uid): string {
        $name = (string) get_user_meta($uid, self::AVATAR_FOTO, true);
        if (!preg_match('/\Accia_' . $uid . '_[a-f0-9]{24}\.(webp|jpg)\z/', $name)) { return ''; }
        $upload = wp_get_upload_dir();
        if (!empty($upload['error'])) { return ''; }
        $file = trailingslashit($upload['basedir']) . 'ccia-perfis/' . $name;
        return is_file($file) ? trailingslashit($upload['baseurl']) . 'ccia-perfis/' . $name : '';
    }
    public static function avatar_html(int $uid, string $extra_class = ''): string {
        [$animal, $color] = self::choice($uid);
        $colors = self::colors();
        $src = plugin_dir_url(dirname(__DIR__) . '/ccia-portal-do-estudante.php') . 'assets/avatares/' . $animal . '.webp';
        $photo = get_user_meta($uid, self::AVATAR_TIPO, true) === 'foto' ? self::photo_url($uid) : '';
        $alt = $photo ? 'Foto pública do colaborador' : 'Avatar de ' . self::animals()[$animal];
        return '<span class="ccia-avatar-circle ' . esc_attr($extra_class) . '" style="--ccia-avatar-bg:' . esc_attr($colors[$color][1]) . '">' .
            '<img src="' . esc_url($photo ?: $src) . '" loading="lazy" decoding="async" alt="' . esc_attr($alt) . '"></span>';
    }

    /** Identificador canônico para evitar homônimos e grafias praticamente idênticas. */
    private static function alias_key(string $name): string {
        // Sufixos numéricos legados não tornam dois pseudônimos iguais realmente distintos.
        $name = preg_replace('/\s*#\s*[0-9]{2,6}\s*$/u', '', trim($name));
        $name = remove_accents($name);
        $name = function_exists('mb_strtolower') ? mb_strtolower($name, 'UTF-8') : strtolower($name);
        return (string) preg_replace('/[^\p{L}\p{N}]+/u', '', $name);
    }

    private static function aliases_too_close(string $a, string $b): bool {
        $first = self::alias_key($a);
        $second = self::alias_key($b);
        if ($first === '' || $second === '') { return false; }
        if ($first === $second) { return true; }
        // Pequenas variações de digitação não devem criar identidades quase idênticas.
        // Para nomes curtos, exigir correspondência exata evita falsos positivos.
        if (strlen($first) < 6 || strlen($second) < 6 || abs(strlen($first) - strlen($second)) > 1) { return false; }
        return levenshtein($first, $second) <= 1;
    }

    /** A checagem utiliza os aliases atuais; não depende de display_name do WordPress. */
    private static function alias_available(string $name, int $except_uid): bool {
        global $wpdb;
        $canonical = self::alias_key($name);
        if (strlen($canonical) < 2) { return false; }
        $option = 'ccia_alias_claim_' . hash('sha256', $canonical);
        $owner = (int) get_option($option, 0);
        if ($owner > 0 && $owner !== $except_uid) { return false; }
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT user_id, meta_value FROM {$wpdb->usermeta} WHERE meta_key = %s AND user_id <> %d",
            self::ALIAS_META, $except_uid
        ), ARRAY_A);
        foreach ((array) $rows as $row) {
            if (self::aliases_too_close($name, (string) $row['meta_value'])) { return false; }
        }
        return true;
    }

    /** add_option usa um índice único no banco e impede reserva exata simultânea. */
    private static function claim_alias(string $name, int $uid): bool {
        $option = 'ccia_alias_claim_' . hash('sha256', self::alias_key($name));
        if ((int) get_option($option, 0) === $uid) { return true; }
        return add_option($option, $uid, '', false);
    }

    private static function release_alias(string $name, int $uid): void {
        if ($name === '') { return; }
        $option = 'ccia_alias_claim_' . hash('sha256', self::alias_key($name));
        if ((int) get_option($option, 0) === $uid) { delete_option($option); }
    }

    private static function generated_name(string $animal, string $color): string {
        $animals = self::animals();
        $colors = self::colors();
        $name = $animals[$animal] ?? 'Capivara';
        $adjective = $colors[$color][0] ?? 'Azul';
        $feminine = in_array($animal, ['capivara','coruja','raposa','onca','lontra','arara','jaguatirica','tartaruga'], true);
        $fem = ['Vermelho'=>'Vermelha','Dourado'=>'Dourada','Roxo'=>'Roxa','Preto'=>'Preta','Branco'=>'Branca','Índigo'=>'Índiga'];
        return $name . ' ' . ($feminine && isset($fem[$adjective]) ? $fem[$adjective] : $adjective);
    }

    private static function profile_edit_url(int $uid): string {
        return add_query_arg('ccia_editar_perfil', '1', self::profile_url($uid));
    }

    /** Dados enviados por POST e verificados no servidor, nunca por parâmetros de URL. */
    public static function save_profile(): void {
        if (!self::can_access() || !is_user_logged_in()) { wp_die('Faça login com uma conta autorizada.', 'CCIA', ['response'=>403]); }
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { wp_die('Método inválido.', 'CCIA', ['response'=>405]); }
        check_admin_referer('ccia_editar_perfil');
        $uid = get_current_user_id();
        $name = isset($_POST['nome_publico']) && is_string($_POST['nome_publico']) ? trim(sanitize_text_field(wp_unslash($_POST['nome_publico']))) : '';
        $animal = isset($_POST['animal']) ? sanitize_key(wp_unslash($_POST['animal'])) : '';
        $color = isset($_POST['cor']) ? sanitize_key(wp_unslash($_POST['cor'])) : '';
        $type = isset($_POST['avatar_tipo']) ? sanitize_key(wp_unslash($_POST['avatar_tipo'])) : '';
        $status = 'salvo';
        $name_len = function_exists('mb_strlen') ? mb_strlen($name, 'UTF-8') : strlen($name);
        if ($name_len < 2 || $name_len > 45 || preg_match('/[<>\[\]{}]/u', $name) ||
            preg_match('/\b(admin(?:istrador)?|moderador(?:a)?|monitor(?:a)?|suporte|oficial|verificad[oa]|ufscar|ccia)\b/i', remove_accents($name)) ||
            !isset(self::animals()[$animal]) || !isset(self::colors()[$color]) || !in_array($type, ['animal','foto'], true)) {
            $status = 'invalido';
        } elseif (!self::alias_available($name, $uid)) {
            $status = 'nomeocupado';
        } else {
            $previous = (string) get_user_meta($uid, self::ALIAS_META, true);
            $changed_key = $previous === '' || self::alias_key($previous) !== self::alias_key($name);
            // Reserva o nome antes de processar imagens, evitando alterações parciais no perfil.
            if (!self::claim_alias($name, $uid)) {
                $status = 'nomeocupado';
            } else {
                $new_photo = '';
                if (!empty($_FILES['foto']['name'])) {
                    $result = self::process_photo($_FILES['foto'], $uid);
                    if (is_wp_error($result)) { $status = 'foto'; }
                    else { $new_photo = $result; $type = 'foto'; }
                }
                if ($status === 'salvo' && $type === 'foto' && !$new_photo && !self::photo_url($uid)) {
                    $status = 'semfoto';
                }
                if ($status === 'salvo') {
                    if ($new_photo !== '') {
                        $old_photo = (string) get_user_meta($uid, self::AVATAR_FOTO, true);
                        update_user_meta($uid, self::AVATAR_FOTO, $new_photo);
                        if ($old_photo && $old_photo !== $new_photo) { self::remove_photo($uid, $old_photo); }
                    }
                    update_user_meta($uid, self::ALIAS_META, $name);
                    update_user_meta($uid, self::AVATAR_ANIMAL, $animal);
                    update_user_meta($uid, self::AVATAR_COR, $color);
                    update_user_meta($uid, self::AVATAR_TIPO, $type);
                    if ($previous !== '' && $changed_key) { self::release_alias($previous, $uid); }
                } elseif ($changed_key) {
                    self::release_alias($name, $uid);
                }
            }
        }
        $url = add_query_arg('ccia_editar_perfil', '1', self::profile_url($uid));
        wp_safe_redirect(add_query_arg('ccia_perfil_status', $status, $url));
        exit;
    }
    private static function process_photo(array $file, int $uid) {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK ||
            !is_uploaded_file($file['tmp_name'] ?? '') || ($file['size'] ?? 0) > 3 * 1024 * 1024 || ($file['size'] ?? 0) < 100) {
            return new WP_Error('foto', 'Arquivo de imagem inválido ou maior que 3 MB.');
        }
        $info = @getimagesize($file['tmp_name']);
        if (!$info || $info[0] > 4000 || $info[1] > 4000 || $info[0] < 64 || $info[1] < 64 ||
            !in_array($info['mime'], ['image/png','image/jpeg','image/webp'], true)) {
            return new WP_Error('foto', 'Use uma imagem JPG, PNG ou WebP válida.');
        }
        require_once ABSPATH . 'wp-admin/includes/image.php';
        $editor = wp_get_image_editor($file['tmp_name']);
        if (is_wp_error($editor)) { return $editor; }
        $resized = $editor->resize(256, 256, true);
        if (is_wp_error($resized)) { return $resized; }
        $editor->set_quality(78);
        $upload = wp_get_upload_dir();
        if (!empty($upload['error'])) { return new WP_Error('foto', 'Pasta de arquivos indisponível.'); }
        $folder = trailingslashit($upload['basedir']) . 'ccia-perfis';
        if (!wp_mkdir_p($folder)) { return new WP_Error('foto', 'Não foi possível criar a pasta.'); }
        // WP_Image_Editor reencoda a imagem, não conserva o arquivo enviado como executável.
        $mime = wp_image_editor_supports(['mime_type'=>'image/webp']) ? 'image/webp' : 'image/jpeg';
        $ext = $mime === 'image/webp' ? 'webp' : 'jpg';
        $filename = 'ccia_' . $uid . '_' . bin2hex(random_bytes(12)) . '.' . $ext;
        $saved = $editor->save($folder . '/' . $filename, $mime);
        return is_wp_error($saved) ? $saved : $filename;
    }
    private static function remove_photo(int $uid, string $name): void {
        if (!preg_match('/\Accia_' . $uid . '_[a-f0-9]{24}\.(webp|jpg)\z/', $name)) { return; }
        $upload = wp_get_upload_dir();
        if (!empty($upload['error'])) { return; }
        $file = trailingslashit($upload['basedir']) . 'ccia-perfis/' . $name;
        if (is_file($file)) { wp_delete_file($file); }
    }

    private static function edit_form(int $uid): string {
        [$animal, $color] = self::choice($uid);
        $current = self::alias($uid);
        $colors = self::colors();
        $animals = self::animals();
        $photo = self::photo_url($uid);
        $type = get_user_meta($uid, self::AVATAR_TIPO, true) === 'foto' && $photo ? 'foto' : 'animal';
        $status = isset($_GET['ccia_perfil_status']) ? sanitize_key(wp_unslash($_GET['ccia_perfil_status'])) : '';
        $messages = ['salvo'=>'Perfil atualizado!', 'invalido'=>'Revise o nome público (2 a 45 caracteres), animal e cor.',
            'nomeocupado'=>'Este nome já pertence a outro perfil ou é muito parecido. Escolha outro nome, animal ou cor.',
            'foto'=>'Imagem inválida. Use JPG, PNG ou WebP de até 3 MB.', 'semfoto'=>'Envie uma foto antes de selecionar esta opção.'];
        ob_start(); ?>
        <div class="ccia-profile-editor" data-ccia-editor data-ccia-stored-photo="<?php echo esc_attr($photo); ?>">
          <?php if (isset($messages[$status])): ?><p class="ccia-mat-alert" role="status"><?php echo esc_html($messages[$status]); ?></p><?php endif; ?>
          <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" enctype="multipart/form-data" class="ccia-profile-form">
            <input type="hidden" name="action" value="ccia_editar_perfil">
            <?php wp_nonce_field('ccia_editar_perfil'); ?>
            <div class="ccia-profile-name-row"><label>Nome público ou pseudônimo
              <input type="text" name="nome_publico" maxlength="45" minlength="2" required value="<?php echo esc_attr($current); ?>" data-ccia-public-name>
            </label><button type="button" data-ccia-generate>Usar pseudônimo do animal</button></div>
            <p class="ccia-profile-hint">Você escolhe como aparecer: nome próprio ou pseudônimo. Para distinguir autores e monitores, cada nome público deve ser exclusivo; grafias quase idênticas também serão recusadas. Seu e-mail institucional não é publicado.</p>
            <h3>Seu avatar</h3>
            <div class="ccia-profile-mode">
              <label><input type="radio" name="avatar_tipo" value="animal" <?php checked($type, 'animal'); ?>> Animal CCIA</label>
              <label><input type="radio" name="avatar_tipo" value="foto" <?php checked($type, 'foto'); ?>> Minha foto</label>
            </div>
            <div class="ccia-profile-animal-chooser" data-ccia-animal-options>
              <label>Cor do avatar
                <select name="cor" data-ccia-color><?php foreach ($colors as $slug=>$v): ?><option value="<?php echo esc_attr($slug); ?>" data-bg="<?php echo esc_attr($v[1]); ?>" <?php selected($slug,$color); ?>><?php echo esc_html($v[0]); ?></option><?php endforeach; ?></select>
              </label>
              <div class="ccia-profile-animal-grid" role="group" aria-label="Escolher animal">
                <?php foreach ($animals as $slug=>$name): ?>
                <label class="ccia-profile-animal-choice"><input type="radio" name="animal" value="<?php echo esc_attr($slug); ?>" data-animal-name="<?php echo esc_attr($name); ?>" <?php checked($slug, $animal); ?>><span class="ccia-profile-animal-img" style="--ccia-avatar-bg:<?php echo esc_attr($colors[$color][1]); ?>"><img src="<?php echo esc_url(plugin_dir_url(dirname(__DIR__) . '/ccia-portal-do-estudante.php') . 'assets/avatares/' . $slug . '.webp'); ?>" alt="" loading="lazy" decoding="async"></span><span><?php echo esc_html($name); ?></span></label>
                <?php endforeach; ?>
              </div>
            </div>
            <div class="ccia-profile-photo-chooser" data-ccia-photo-options>
              <?php if ($photo): ?><p>Foto atual: <?php echo self::avatar_html($uid, 'ccia-avatar-large'); ?></p><?php endif; ?>
              <label>Enviar foto (JPG, PNG ou WebP, até 3 MB)
                <input type="file" name="foto" accept="image/png,image/jpeg,image/webp" data-ccia-profile-file>
              </label>
              <p class="ccia-profile-hint">Sua foto ficará pública e poderá identificar você. O servidor reduzirá a imagem para 256 × 256 pixels. Evite fotos com informações pessoais no fundo.</p>
            </div>
            <div class="ccia-profile-preview"><span>Prévia pública</span><div class="ccia-profile-preview-row"><?php echo self::avatar_html($uid, 'ccia-avatar-large'); ?><strong data-ccia-preview-name><?php echo esc_html($current); ?></strong></div></div>
            <div class="ccia-profile-controls"><button type="submit">Salvar perfil</button><a href="<?php echo esc_url(self::profile_url($uid)); ?>">Cancelar</a></div>
          </form>
        </div>
        <?php return (string) ob_get_clean();
    }

    public static function can_access(): bool { return CCIA_Biblioteca_Colaborativa::can_access(); }

    private static function esc_status_redirect(string $status): void {
        $referer = wp_validate_redirect(wp_get_referer() ?: '', home_url('/biblioteca-colaborativa/'));
        wp_safe_redirect(add_query_arg('ccia_com_status', $status, remove_query_arg('ccia_com_status', $referer)) . '#ccia-materiais');
        exit;
    }

    public static function messages(): string {
        $status = isset($_GET['ccia_com_status']) ? sanitize_key(wp_unslash($_GET['ccia_com_status'])) : '';
        $messages = [
            'comentado' => 'Comentário publicado. Obrigado por contribuir!',
            'denunciado' => 'Comentário denunciado. A equipe do CCIA poderá analisar.',
            'repetida' => 'Você já denunciou este comentário.',
            'limite' => 'Muitas ações em pouco tempo. Tente novamente mais tarde.',
            'invalido' => 'Não foi possível registrar. Confira os dados.',
            'erro' => 'Não foi possível salvar. Tente novamente.',
        ];
        return isset($messages[$status]) ? '<p class="ccia-mat-alert" role="status">' . esc_html($messages[$status]) . '</p>' : '';
    }

    private static function allowed_post(int $post_id): bool {
        if (!self::can_access() || !$post_id) { return false; }
        $post = get_post($post_id);
        return $post instanceof WP_Post && $post->post_type === 'ccia_material' && $post->post_status === 'publish';
    }

    /** Pseudônimo atribuído uma única vez; não usa nome, login nem e-mail da conta. */
    public static function alias(int $uid): string {
        if ($uid < 1 || !get_userdata($uid)) { return 'Colaborador'; }
        $existing = get_user_meta($uid, self::ALIAS_META, true);
        if (is_string($existing) && $existing !== '') { return $existing; }
        // Usar exclusivamente a coleção atual de avatares, em vez de gerar Tatu, Sabiá etc.
        $pairs = [];
        foreach (array_keys(self::animals()) as $animal) {
            foreach (array_keys(self::colors()) as $color) { $pairs[] = [$animal, $color]; }
        }
        shuffle($pairs);
        foreach ($pairs as [$animal, $color]) {
            $candidate = self::generated_name($animal, $color);
            if (self::alias_available($candidate, $uid) && self::claim_alias($candidate, $uid)) {
                if (add_user_meta($uid, self::ALIAS_META, $candidate, true)) {
                    update_user_meta($uid, self::AVATAR_ANIMAL, $animal);
                    update_user_meta($uid, self::AVATAR_COR, $color);
                    return $candidate;
                }
                self::release_alias($candidate, $uid);
                $current = (string) get_user_meta($uid, self::ALIAS_META, true);
                if ($current !== '') { return $current; }
            }
        }
        // Reserva um identificador pouco previsível se as 288 combinações acabarem.
        for ($i=0; $i<10; $i++) {
            $candidate = 'Colaborador ' . strtoupper(bin2hex(random_bytes(5)));
            if (self::alias_available($candidate, $uid) && self::claim_alias($candidate, $uid)) {
                if (add_user_meta($uid, self::ALIAS_META, $candidate, true)) { return $candidate; }
                self::release_alias($candidate, $uid);
            }
        }
        return 'Colaborador';
    }

    private static function token(int $uid): string {
        if (!$uid || !get_userdata($uid)) { return ''; }
        $existing = (string) get_user_meta($uid, self::TOKEN_META, true);
        if (preg_match('/\A[a-f0-9]{24}\z/', $existing)) { return $existing; }
        $fresh = bin2hex(random_bytes(12));
        add_user_meta($uid, self::TOKEN_META, $fresh, true);
        return (string) get_user_meta($uid, self::TOKEN_META, true);
    }

    private static function profile_url(int $uid): string {
        $token = self::token($uid);
        $page_id = get_queried_object_id();
        $base = ($page_id && get_post_type($page_id) === 'page') ? get_permalink($page_id) : home_url('/biblioteca-colaborativa/');
        return $token ? add_query_arg('ccia_perfil', $token, $base) : $base;
    }

    private static function monitorias(int $uid): array {
        $items = get_user_meta($uid, self::MONITOR_META, true);
        return is_array($items) ? $items : [];
    }

    /** Identificação por disciplina: nunca confunde monitoria de Banco de Dados com outra matéria. */
    public static function monitor_label(int $uid, string $subject_key): string {
        if (!$subject_key) { return ''; }
        $record = self::monitorias($uid)[$subject_key] ?? null;
        if (!is_array($record) || empty($record['period'])) { return ''; }
        return 'Monitor verificado · ' . (string) $record['period'];
    }

    public static function author_tag(int $uid, string $subject_key): string {
        if ($uid < 1) { return '<span class="ccia-com-author">Colaborador</span>'; }
        $alias = self::alias($uid);
        $link = self::profile_url($uid);
        $badge = self::monitor_label($uid, $subject_key);
        return '<div class="ccia-com-author">' . self::avatar_html($uid, 'ccia-com-avatar') . '<a href="' . esc_url($link) . '">' . esc_html($alias) . '</a>' .
            ($badge ? '<span class="ccia-com-monitor">' . esc_html($badge) . '</span>' : '') . '</div>';
    }

    public static function profile_link(): string {
        if (!self::can_access()) { return ''; }
        return '<a class="ccia-com-profile-link" href="' . esc_url(self::profile_url(get_current_user_id())) . '">Meu perfil de colaborador ↗</a>';
    }

    public static function profile_screen(?int $own_uid = null): ?string {
        if ($own_uid === null && !isset($_GET['ccia_perfil'])) { return null; }
        if (!self::can_access()) { return '<p>Entre com sua conta institucional para acessar este perfil.</p>'; }
        $inside_account = $own_uid !== null;
        if ($inside_account) {
            // A aba Meu perfil nunca permite visualizar o extrato de outro estudante.
            if ($own_uid !== get_current_user_id()) { return '<p>Perfil indisponível.</p>'; }
            $uid = $own_uid;
        } else {
            $token = sanitize_text_field(wp_unslash($_GET['ccia_perfil']));
            if (!preg_match('/\A[a-f0-9]{24}\z/', $token)) { return '<p>Perfil indisponível.</p>'; }
            $users = get_users(['meta_key' => self::TOKEN_META, 'meta_value' => $token, 'number' => 1]);
            $user = $users ? $users[0] : null;
            if (!$user) { return '<p>Perfil indisponível.</p>'; }
            $uid = (int) $user->ID;
        }
        $alias = self::alias($uid);
        $materials = get_posts(['post_type' => 'ccia_material', 'post_status' => 'publish', 'author' => $uid,
            'numberposts' => 12, 'orderby' => 'date', 'order' => 'DESC']);
        $total = (int) count_user_posts($uid, 'ccia_material', true);
        // Somatório para contribuições atualmente publicadas; preserva a privacidade da autoria.
        $useful = 0;
        foreach (get_posts(['post_type' => 'ccia_material', 'post_status' => 'publish', 'author' => $uid, 'numberposts' => -1, 'fields' => 'ids']) as $id) {
            $votes = get_post_meta((int) $id, '_ccia_mat_votantes', true);
            $useful += is_array($votes) ? count($votes) : 0;
        }
        $periods = self::monitorias($uid);
        $back = remove_query_arg('ccia_perfil', get_permalink() ?: home_url('/biblioteca-colaborativa/'));
        ob_start(); ?>
        <section class="ccia-mat ccia-com-profile" id="ccia-materiais">
            <?php if (!$inside_account): ?><a href="<?php echo esc_url($back); ?>" class="ccia-com-back">← Voltar à biblioteca</a><?php endif; ?>
            <span class="ccia-mat-eyebrow">CCIA / COMUNIDADE / <?php echo $uid === get_current_user_id() ? 'MEU PERFIL' : 'COLABORADOR'; ?></span>
            <div class="ccia-profile-header"><?php echo self::avatar_html($uid, 'ccia-avatar-large'); ?><div><h2><?php echo esc_html($alias); ?><span class="ccia-mat-dot">.</span></h2>
            <?php if ($uid === get_current_user_id()): ?><a class="ccia-com-edit-link" href="<?php echo esc_url(self::profile_edit_url($uid)); ?>">Editar meu perfil</a><?php endif; ?></div></div>
            <?php if ($uid === get_current_user_id() && isset($_GET['ccia_editar_perfil'])): echo self::edit_form($uid); endif; ?>
            <p class="ccia-com-profile-subtitle">Perfil público da comunidade. O e-mail institucional não é exibido. Seu Banco CCIA é privado.</p>
            <div class="ccia-com-stats"><span><strong><?php echo esc_html((string) $total); ?></strong> materiais publicados</span><span><strong><?php echo esc_html((string) $useful); ?></strong> votos úteis recebidos</span></div>
            <?php if ($uid === get_current_user_id()): ?>
                <?php $review_count = (int) count_user_posts($uid, 'ccia_avaliacao', true); ?>
                <div class="ccia-profile-own-activity"><span><b><?php echo esc_html((string) $review_count); ?></b> avaliações publicadas por você</span><small>Este número é privado: suas avaliações não são associadas publicamente ao seu perfil.</small></div>
                <?php if (function_exists('ccia_banco_total_horas_usuario') && shortcode_exists('ccia_banco_ccia')):
                    $banco_totais = [
                        'complementares' => (float) ccia_banco_total_horas_usuario($uid, 'complementares'),
                        'extensao' => (float) ccia_banco_total_horas_usuario($uid, 'extensao'),
                        'bitsao' => (float) ccia_banco_total_horas_usuario($uid, 'bitsao'),
                    ];
                    $banco_format = function ($v) { return number_format_i18n($v, abs($v - (float) round($v)) < .001 ? 0 : 1); };
                ?>
                <div class="ccia-profile-bank-private" aria-label="Banco CCIA — saldos privados">
                    <div class="ccia-profile-bank-heading"><span class="ccia-mat-eyebrow">SÓ VOCÊ PODE VER</span><h3>Meu Banco CCIA<span class="ccia-mat-dot">.</span></h3><p>Horas e BitSão de atividades realizadas com o CCIA. Esses valores não representam a carga horária acadêmica total reconhecida pela UFSCar.</p></div>
                    <div class="ccia-profile-bank-preview">
                        <div><small>Complementares · CCIA</small><strong><?php echo esc_html($banco_format($banco_totais['complementares'])); ?> h</strong></div>
                        <div><small>Extensão · CCIA</small><strong><?php echo esc_html($banco_format($banco_totais['extensao'])); ?> h</strong></div>
                        <div><small>BitSão</small><strong><?php echo esc_html($banco_format($banco_totais['bitsao'])); ?></strong></div>
                    </div>
                    <details class="ccia-profile-bank-expand"><summary>Abrir meu extrato, certificados e recompensas <span aria-hidden="true">⌄</span></summary><div class="ccia-profile-bank-expand-body"><?php echo CCIA_Portal_Estudante::render_bank_inside_profile(); // shortcode restringe dados ao usuário logado. ?></div></details>
                </div>
                <?php endif; ?>
            <?php endif; ?>
            <?php if ($periods): ?><div class="ccia-com-monitor-list"><strong>Monitorias verificadas pelo CCIA</strong>
                <?php foreach ($periods as $subject => $record): if (!is_array($record)) { continue; } ?><p><?php echo esc_html(($record['name'] ?? $subject) . ' · ' . ($record['period'] ?? '')); ?></p><?php endforeach; ?>
            </div><?php endif; ?>
            <h3>Materiais compartilhados</h3>
            <?php if (!$materials): ?><p class="ccia-mat-empty">Este colaborador ainda não tem materiais públicos.</p><?php endif; ?>
            <div class="ccia-com-profile-materials"><?php foreach ($materials as $material): ?>
                <article><strong><?php echo esc_html($material->post_title); ?></strong><span><?php echo esc_html((string) get_post_meta($material->ID, '_ccia_mat_subject_name', true)); ?></span></article>
            <?php endforeach; ?></div>
        </section>
        <?php return (string) ob_get_clean();
    }

    private static function comments(int $post_id, int $limit = 15): array {
        return get_comments(['post_id' => $post_id, 'type' => 'ccia_discussao', 'status' => 'approve', 'number' => $limit,
            'orderby' => 'comment_date_gmt', 'order' => 'DESC']);
    }

    /** Carrega a conversa apenas quando aberta, sem renderizar centenas de comentários na grade. */
    public static function interaction(int $post_id): string {
        $votes = get_post_meta($post_id, '_ccia_mat_votantes', true);
        $votes = is_array($votes) ? array_values(array_unique(array_map('absint', $votes))) : [];
        $voted = in_array(get_current_user_id(), $votes, true);
        $comment_count = (int) get_comments(['post_id' => $post_id, 'type' => 'ccia_discussao', 'status' => 'approve', 'count' => true]);
        ob_start(); ?>
        <div class="ccia-com-actions">
            <button type="button" class="ccia-com-vote<?php echo $voted ? ' is-on' : ''; ?>" data-ccia-com-vote="<?php echo esc_attr((string) $post_id); ?>" data-nonce="<?php echo esc_attr(wp_create_nonce('ccia_vote_mat_' . $post_id)); ?>" aria-pressed="<?php echo $voted ? 'true' : 'false'; ?>">♥ Útil <span data-ccia-vote-count><?php echo esc_html((string) count($votes)); ?></span></button>
            <button type="button" data-ccia-open-discussion="<?php echo esc_attr((string) $post_id); ?>" data-discussion-nonce="<?php echo esc_attr(wp_create_nonce('ccia_discussion_' . $post_id)); ?>">Comentários (<?php echo esc_html((string) $comment_count); ?>)</button>
        </div>
        <?php return (string) ob_get_clean();
    }

    public static function load_discussion(): void {
        if (!self::can_access()) { wp_send_json_error(['message' => 'Faça login novamente.'], 403); }
        $id = isset($_POST['id']) ? absint($_POST['id']) : 0;
        if (!check_ajax_referer('ccia_discussion_' . $id, 'nonce', false)) { wp_send_json_error(['message' => 'Sessão expirada. Atualize a página.'], 403); }
        if (!self::allowed_post($id)) { wp_send_json_error(['message' => 'Material indisponível.'], 404); }
        wp_send_json_success(['html' => self::discussion_html($id)]);
    }

    private static function discussion_html(int $post_id): string {
        $comments = self::comments($post_id, 15);
        $comment_count = (int) get_comments(['post_id' => $post_id, 'type' => 'ccia_discussao', 'status' => 'approve', 'count' => true]);
        $material = get_post($post_id);
        if (!$material) { return ''; }
        ob_start(); ?>
        <dialog class="ccia-com-discussion" data-ccia-discussion="<?php echo esc_attr((string) $post_id); ?>" aria-label="Comentários do material">
            <div class="ccia-com-dialog-head"><div><span class="ccia-mat-eyebrow">BIBLIOTECA / CONVERSA</span><h3><?php echo esc_html($material->post_title); ?></h3></div><button type="button" data-ccia-discussion-close aria-label="Fechar">×</button></div>
            <div class="ccia-com-comment-list">
                <?php if (!$comments): ?><p class="ccia-com-empty">Ninguém comentou ainda. Seja a primeira pessoa a contribuir.</p><?php endif; ?>
                <?php foreach ($comments as $comment): ?>
                    <article class="ccia-com-comment">
                        <div class="ccia-com-comment-header">
                            <?php echo self::author_tag((int) $comment->user_id, (string) get_post_meta($post_id, '_ccia_mat_subject', true)); // HTML gerado com escape. ?>
                            <time><?php echo esc_html(wp_date('d/m/Y', strtotime($comment->comment_date_gmt . ' UTC'))); ?></time>
                        </div>
                        <p><?php echo nl2br(esc_html($comment->comment_content)); ?></p>
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="ccia-com-report-inline">
                            <input type="hidden" name="action" value="ccia_denunciar_comentario">
                            <input type="hidden" name="id" value="<?php echo esc_attr((string) $comment->comment_ID); ?>">
                            <?php wp_nonce_field('ccia_denunciar_comentario_' . $comment->comment_ID); ?>
                            <label>Denunciar<select name="motivo" required><option value="">Motivo</option><option value="ofensa">Ofensa</option><option value="erro">Informação incorreta</option><option value="privacidade">Dados pessoais</option><option value="spam">Spam</option></select></label>
                            <button type="submit">Enviar denúncia</button>
                        </form>
                    </article>
                <?php endforeach; ?>
                <?php if ($comment_count > count($comments)): ?><p class="ccia-com-empty">Exibindo os <?php echo esc_html((string) count($comments)); ?> comentários mais recentes.</p><?php endif; ?>
            </div>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="ccia-com-comment-form">
                <input type="hidden" name="action" value="ccia_comentar_material">
                <input type="hidden" name="id" value="<?php echo esc_attr((string) $post_id); ?>">
                <?php wp_nonce_field('ccia_comentar_material_' . $post_id); ?>
                <label>Seu comentário <span>como <?php echo esc_html(self::alias(get_current_user_id())); ?></span><textarea name="comentario" maxlength="750" rows="3" required placeholder="Compartilhe uma dica, correção ou dúvida sobre este material."></textarea></label>
                <div class="ccia-com-form-actions"><button type="button" data-ccia-discussion-close>Cancelar</button><button type="submit">Publicar comentário</button></div>
            </form>
        </dialog>
        <?php return (string) ob_get_clean();
    }

    public static function vote(): void {
        if (!self::can_access()) { wp_send_json_error(['message' => 'Faça login novamente.'], 403); }
        $id = isset($_POST['id']) ? absint($_POST['id']) : 0;
        if (!check_ajax_referer('ccia_vote_mat_' . $id, 'nonce', false)) { wp_send_json_error(['message' => 'Sessão expirada. Atualize a página.'], 403); }
        if (!self::allowed_post($id)) { wp_send_json_error(['message' => 'Material indisponível.'], 404); }
        $uid = get_current_user_id();
        $votes = get_post_meta($id, '_ccia_mat_votantes', true);
        $votes = is_array($votes) ? array_values(array_unique(array_map('absint', $votes))) : [];
        $key = array_search($uid, $votes, true);
        if ($key === false) { $votes[] = $uid; } else { unset($votes[$key]); }
        $votes = array_values($votes);
        update_post_meta($id, '_ccia_mat_votantes', $votes);
        wp_send_json_success(['count' => count($votes), 'active' => in_array($uid, $votes, true)]);
    }

    public static function comment(): void {
        if (!self::can_access()) { CCIA_Biblioteca_Colaborativa::deny(); }
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { wp_die('Método não permitido.', 'CCIA', ['response' => 405]); }
        $id = isset($_POST['id']) ? absint($_POST['id']) : 0;
        check_admin_referer('ccia_comentar_material_' . $id);
        $body = isset($_POST['comentario']) && is_string($_POST['comentario']) ? trim(sanitize_textarea_field(wp_unslash($_POST['comentario']))) : '';
        if (!self::allowed_post($id) || strlen($body) < 2 || strlen($body) > self::MAX_COMMENT * 4) { self::esc_status_redirect('invalido'); }
        if ((function_exists('mb_strlen') ? mb_strlen($body, 'UTF-8') : strlen($body)) > self::MAX_COMMENT) { self::esc_status_redirect('invalido'); }
        $uid = get_current_user_id();
        $rate_key = 'ccia_comments_' . $uid;
        if ((int) get_transient($rate_key) >= 12) { self::esc_status_redirect('limite'); }
        $inserted = wp_insert_comment([
            'comment_post_ID' => $id, 'user_id' => $uid, 'comment_author' => self::alias($uid),
            'comment_author_email' => '', 'comment_content' => $body,
            'comment_type' => 'ccia_discussao', 'comment_approved' => 1,
            'comment_date' => current_time('mysql'), 'comment_date_gmt' => current_time('mysql', true),
        ]);
        if (!$inserted) { self::esc_status_redirect('erro'); }
        set_transient($rate_key, (int) get_transient($rate_key) + 1, HOUR_IN_SECONDS);
        self::esc_status_redirect('comentado');
    }

    public static function report_comment(): void {
        if (!self::can_access()) { CCIA_Biblioteca_Colaborativa::deny(); }
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { wp_die('Método não permitido.', 'CCIA', ['response' => 405]); }
        $id = isset($_POST['id']) ? absint($_POST['id']) : 0;
        check_admin_referer('ccia_denunciar_comentario_' . $id);
        $comment = get_comment($id);
        $reason = isset($_POST['motivo']) ? sanitize_key(wp_unslash($_POST['motivo'])) : '';
        if (!$comment || $comment->comment_type !== 'ccia_discussao' || $comment->comment_approved !== '1' ||
            !self::allowed_post((int) $comment->comment_post_ID) || !in_array($reason, ['ofensa','erro','privacidade','spam'], true)) { self::esc_status_redirect('invalido'); }
        $uid = get_current_user_id();
        $reports = get_comment_meta($id, '_ccia_denuncias', true);
        $reports = is_array($reports) ? $reports : [];
        if (isset($reports[$uid])) { self::esc_status_redirect('repetida'); }
        $key = 'ccia_comment_reports_' . $uid;
        if ((int) get_transient($key) >= 8) { self::esc_status_redirect('limite'); }
        $reports[$uid] = ['reason' => $reason, 'date' => time()];
        update_comment_meta($id, '_ccia_denuncias', $reports);
        set_transient($key, (int) get_transient($key) + 1, HOUR_IN_SECONDS);
        self::esc_status_redirect('denunciado');
    }

    public static function admin_pages(): void {
        add_submenu_page('ccia-materiais', 'Comentários e denúncias', 'Comentários', 'ccia_moderar_materiais', 'ccia-comentarios', [__CLASS__, 'comments_admin']);
        add_submenu_page('ccia-materiais', 'Monitores verificados', 'Monitores', 'manage_options', 'ccia-monitores', [__CLASS__, 'monitors_admin']);
    }

    public static function comments_admin(): void {
        if (!current_user_can('ccia_moderar_materiais')) { wp_die('Sem permissão.', 'CCIA', ['response' => 403]); }
        $mode = isset($_GET['modo']) && $_GET['modo'] === 'todos' ? 'todos' : 'denuncias';
        // WordPress limita o resultado para evitar uma tabela enorme.
        $query = ['type' => 'ccia_discussao', 'status' => 'all', 'number' => 60, 'orderby' => 'comment_date_gmt', 'order' => 'DESC'];
        if ($mode === 'denuncias') { $query['meta_query'] = [['key' => '_ccia_denuncias', 'compare' => 'EXISTS']]; }
        $comments = get_comments($query);
        echo '<div class="wrap"><h1>CCIA — Comentários dos materiais</h1><p>Somente a equipe autorizada vê os autores internos. Comentários denunciados aguardam decisão da moderação.</p>';
        echo '<p><a class="button ' . ($mode === 'denuncias' ? 'button-primary' : '') . '" href="' . esc_url(admin_url('admin.php?page=ccia-comentarios')) . '">Denunciados</a> <a class="button ' . ($mode === 'todos' ? 'button-primary' : '') . '" href="' . esc_url(admin_url('admin.php?page=ccia-comentarios&modo=todos')) . '">Recentes</a></p>';
        echo '<table class="widefat striped"><thead><tr><th>Comentário</th><th>Autor (interno)</th><th>Denúncias</th><th>Ações</th></tr></thead><tbody>';
        $shown = 0;
        foreach ($comments as $comment) {
            $reports = get_comment_meta($comment->comment_ID, '_ccia_denuncias', true);
            if (!is_array($reports)) { $reports = []; }
            if ($mode === 'denuncias' && !$reports) { continue; }
            $shown++;
            $user = get_userdata((int) $comment->user_id);
            $material = get_post($comment->comment_post_ID);
            echo '<tr><td><strong>' . esc_html($material ? $material->post_title : 'Material indisponível') . '</strong><p>' . esc_html($comment->comment_content) . '</p><small>Status: ' . esc_html($comment->comment_approved === '1' ? 'Publicado' : 'Ocultado') . '</small></td>';
            echo '<td>' . esc_html($user ? $user->display_name . ' (' . $user->user_email . ')' : 'Conta indisponível') . '</td>';
            $labels = []; foreach ($reports as $r) { if (is_array($r)) { $labels[] = (string) ($r['reason'] ?? 'Outro'); } }
            echo '<td>' . esc_html(implode(', ', $labels)) . '</td><td>';
            foreach (['ocultar' => 'Ocultar', 'restaurar' => 'Restaurar', 'resolver' => 'Resolver denúncia', 'excluir' => 'Excluir'] as $action => $label) {
                if ($action === 'excluir' && !current_user_can('manage_options')) { continue; }
                if ($action === 'ocultar' && $comment->comment_approved !== '1') { continue; }
                if ($action === 'restaurar' && $comment->comment_approved === '1') { continue; }
                if ($action === 'resolver' && !$reports) { continue; }
                echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:inline-block;margin:2px">';
                echo '<input type="hidden" name="action" value="ccia_moderar_comentario"><input type="hidden" name="id" value="' . esc_attr((string) $comment->comment_ID) . '"><input type="hidden" name="decisao" value="' . esc_attr($action) . '">';
                wp_nonce_field('ccia_moderar_comentario_' . $comment->comment_ID);
                echo '<button type="submit" class="button" ' . ($action === 'excluir' ? 'onclick="return confirm(\'Excluir definitivamente este comentário?\')"' : '') . '>' . esc_html($label) . '</button></form>';
            }
            echo '</td></tr>';
        }
        if (!$shown) { echo '<tr><td colspan="4">Nenhum comentário nesta lista.</td></tr>'; }
        echo '</tbody></table></div>';
    }

    public static function moderate_comment(): void {
        if (!current_user_can('ccia_moderar_materiais')) { wp_die('Sem permissão.', 'CCIA', ['response' => 403]); }
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { wp_die('Método não permitido.', 'CCIA', ['response' => 405]); }
        $id = isset($_POST['id']) ? absint($_POST['id']) : 0;
        check_admin_referer('ccia_moderar_comentario_' . $id);
        $decision = isset($_POST['decisao']) ? sanitize_key(wp_unslash($_POST['decisao'])) : '';
        $comment = get_comment($id);
        if (!$comment || $comment->comment_type !== 'ccia_discussao') { wp_die('Comentário inválido.', 'CCIA', ['response' => 400]); }
        if ($decision === 'ocultar') { wp_set_comment_status($id, 'hold'); }
        elseif ($decision === 'restaurar') { wp_set_comment_status($id, 'approve'); }
        elseif ($decision === 'resolver') { delete_comment_meta($id, '_ccia_denuncias'); }
        elseif ($decision === 'excluir' && current_user_can('manage_options')) { wp_delete_comment($id, true); }
        else { wp_die('Ação não permitida.', 'CCIA', ['response' => 400]); }
        wp_safe_redirect(admin_url('admin.php?page=ccia-comentarios')); exit;
    }

    public static function monitors_admin(): void {
        if (!current_user_can('manage_options')) { wp_die('Sem permissão.', 'CCIA', ['response' => 403]); }
        $catalog = CCIA_Biblioteca_Colaborativa::subject_catalog_for_notes();
        $users = get_users(['meta_key' => self::MONITOR_META, 'compare' => 'EXISTS', 'number' => 100]);
        echo '<div class="wrap"><h1>CCIA — Monitores verificados</h1><p>Somente administradores podem confirmar vínculos de monitoria. Verifique a nomeação antes de conceder o selo.</p>';
        if (isset($_GET['ccia_monitor_status'])) { echo '<div class="notice notice-info"><p>' . esc_html(sanitize_text_field(wp_unslash($_GET['ccia_monitor_status']))) . '</p></div>'; }
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="max-width:560px">';
        echo '<input type="hidden" name="action" value="ccia_gerenciar_monitor">'; wp_nonce_field('ccia_gerenciar_monitor');
        echo '<p><label><strong>E-mail da conta cadastrada</strong><br><input type="email" required name="email" style="width:100%" placeholder="estudante@estudante.ufscar.br"></label></p>';
        echo '<p><label><strong>Disciplina</strong><br><select name="disciplina" required style="width:100%"><option value="">Selecione uma disciplina</option>';
        foreach ($catalog as $subject => $item) { echo '<option value="' . esc_attr($subject) . '">' . esc_html($item['name']) . '</option>'; }
        echo '</select></label></p>';
        echo '<p><label><strong>Período da monitoria</strong><br><input name="periodo" type="text" pattern="20[0-9]{2}/[12]" maxlength="6" placeholder="2026/2" required></label></p>';
        echo '<p><label><strong>Operação</strong><br><select name="operacao"><option value="adicionar">Verificar monitoria</option><option value="retirar">Retirar selo</option></select></label></p>';
        echo '<p><button type="submit" class="button button-primary">Salvar monitoria</button></p></form>';
        echo '<h2>Monitores cadastrados</h2><table class="widefat striped"><thead><tr><th>Conta (interno)</th><th>Disciplina</th><th>Período</th></tr></thead><tbody>';
        $found = false;
        foreach ($users as $user) { foreach (self::monitorias((int) $user->ID) as $record) {
            if (!is_array($record)) { continue; } $found = true;
            echo '<tr><td>' . esc_html($user->user_email) . '</td><td>' . esc_html((string) ($record['name'] ?? '')) . '</td><td>' . esc_html((string) ($record['period'] ?? '')) . '</td></tr>';
        } }
        if (!$found) { echo '<tr><td colspan="3">Nenhum monitor cadastrado.</td></tr>'; }
        echo '</tbody></table></div>';
    }

    public static function manage_monitor(): void {
        if (!current_user_can('manage_options')) { wp_die('Sem permissão.', 'CCIA', ['response' => 403]); }
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { wp_die('Método não permitido.', 'CCIA', ['response' => 405]); }
        check_admin_referer('ccia_gerenciar_monitor');
        $email = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';
        $subject = isset($_POST['disciplina']) ? sanitize_text_field(wp_unslash($_POST['disciplina'])) : '';
        $period = isset($_POST['periodo']) ? sanitize_text_field(wp_unslash($_POST['periodo'])) : '';
        $operation = isset($_POST['operacao']) ? sanitize_key(wp_unslash($_POST['operacao'])) : '';
        $catalog = CCIA_Biblioteca_Colaborativa::subject_catalog_for_notes();
        $user = get_user_by('email', $email);
        $valid_student = $user && in_array('ccia_estudante', (array) $user->roles, true) &&
            substr(strtolower($email), -strlen('@estudante.ufscar.br')) === '@estudante.ufscar.br' && get_user_meta($user->ID, '_ccia_email_verificado', true) === '1';
        $status = 'Verifique o e-mail, a disciplina, o período e a confirmação institucional.';
        if ($valid_student && isset($catalog[$subject]) && preg_match('/\A20\d{2}\/[12]\z/', $period) && in_array($operation, ['adicionar','retirar'], true)) {
            $records = self::monitorias((int) $user->ID);
            if ($operation === 'adicionar') {
                $records[$subject] = ['name' => $catalog[$subject]['name'], 'period' => $period];
            } else { unset($records[$subject]); }
            update_user_meta($user->ID, self::MONITOR_META, $records);
            $status = 'Monitoria atualizada.';
        }
        wp_safe_redirect(add_query_arg('ccia_monitor_status', $status, admin_url('admin.php?page=ccia-monitores')));
        exit;
    }
}
