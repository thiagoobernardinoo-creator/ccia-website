# Compartilhamento e sincronização — CCIA

## 1. Ver o site como visitante, sem hospedagem paga

O **WordPress Studio** oferece prévias temporárias da instalação local:

1. Abra o WordPress Studio e selecione o site atual do CCIA.
2. Clique em **Share** (Compartilhar).
3. Faça login na conta WordPress.com, caso seja solicitado.
4. Clique em **Create preview**.
5. Abra e teste a URL gerada **sem sessão administrativa** antes de enviá-la ao revisor.

A prévia dura sete dias após a última atualização e pode ser atualizada pelo mesmo painel. Consulte a [documentação do WordPress Studio](https://developer.wordpress.com/docs/developer-tools/studio/preview-sites/).

**Importante:** uma prévia exposta publicamente não deve conter usuários de produção, dados pessoais, segredos, tokens, credenciais SMTP ou permissões administrativas abertas.

## 2. Dar acesso ao código privado

No GitHub: **Settings → Collaborators and teams** (ou **Collaborators**) → **Add people**. Convide pelo usuário GitHub ou e-mail. Quem receber acesso poderá clonar o repositório e revisar as alterações.

## 3. Exportar o WordPress Studio atual

No WordPress Studio: selecione o site → abra o **menu do site** (ícone de globo ou botão direito) → **Export → Export site** → salve o arquivo `.zip`.

Documentação: [Importar e exportar](https://developer.wordpress.com/pt-br/docs/ferramentas-de-desenvolvedor/studio/importar-exportar/).

### Não enviar a exportação bruta ao GitHub

A exportação completa pode conter `wp-config.php`, configuração local, banco de dados, e-mails, nomes e outros dados pessoais. Ela deve ser tratada apenas como backup temporário e **higienizada antes de compartilhar**.

Para uma entrega de código, extrair e versionar principalmente:
- `wp-content/themes/<tema-CCIA>/`;
- `wp-content/plugins/<plugins-personalizados-CCIA>/`;
- ativos necessários e autorizados;
- instruções de inicialização e `.env.example` sem senhas reais.

Não publicar `wp-config.php`, `.env`, `sql/`, `wp-content/uploads` com dados privados, ou conteúdo protegido por direitos autorais.

Para uma demonstração reproduzível, preparar separadamente um **banco de demonstração anonimizado e inspecionado**, sem dados reais de estudantes.

## 4. Critérios para considerar o repositório atualizado

- [ ] Conferir os arquivos finais do tema instalado no Studio.
- [ ] Conferir todas as versões dos plugins próprios atualmente ativados.
- [ ] Sincronizar código, sem credenciais.
- [ ] Adicionar instruções de instalação fiel e dados fictícios autorizados para demonstração.
- [ ] Validar navegação, tema, plugins e permissões em um ambiente limpo.
- [ ] Testar compartilhamento com usuário GitHub convidado.
- [ ] Opcional: criar a prévia de sete dias pelo Studio para apresentação visual.

**Estado atual:** código da primeira implementação no GitHub; snapshot completo do Studio ainda não fornecido.
