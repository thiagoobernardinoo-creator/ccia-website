# Compartilhar o projeto CCIA

## Revisão do código

Compartilhe o repositório privado com a pessoa pelo GitHub em **Settings → Collaborators → Add people**. Evite tornar público enquanto não houver revisão de segurança e direitos de imagens.

## Ver o site atual no navegador

A cópia do GitHub contém código, não a instalação WordPress Studio completa. Para visualizar o site sem configurar servidor local, abra WordPress Studio no computador original → selecione o site → Share → Create preview → teste o endereço em uma janela anônima → compartilhe o link temporário.

Uma prévia não deve conter registros reais de estudantes ou configurações administrativas acessíveis.

## Atualizar o GitHub

A pessoa responsável deve fazer um commit contendo o diretório `wp-content/` deste pacote, sem o banco SQL ou `wp-config.php`, usando GitHub Desktop ou Git. Não coloque o ZIP bruto do Studio no GitHub.

## Sobre executar uma réplica local

O ambiente Docker incluído começa com banco vazio. Para reproduzir a aparência editorial do site original é necessário fornecer páginas, menus e configurações em uma base de dados **anonimizada**, revisada separadamente. Não forneça exportação bruta do Studio a terceiros.
