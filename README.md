# CCIA — Portal acadêmico da UFSCar Sorocaba

Repositório do projeto de site do **Centro Acadêmico de Ciência da Computação e Ciência de Dados e Inteligência Artificial (CCIA)**, da Universidade Federal de São Carlos — Campus Sorocaba.

Domínio previsto: `cciaufscar.com.br`.

> **Estado do repositório (04/11/2026):** a pasta `CCIA_site_primeira_implementacao/` contém a **base histórica v0.2**, não a última instalação do WordPress Studio. A sincronização do código atualizado ainda depende de uma exportação sanitizada da instalação local. Não confunda a base atual com a versão integral do portal.

## O que está sendo desenvolvido

- Portal acadêmico para estudantes de Ciência da Computação e Ciência de Dados e IA;
- Fluxogramas interativos de progressão curricular para BCC e CDIA;
- Avaliações de disciplinas, materiais colaborativos e banco de provas antigas;
- Calculadora de notas, contador de faltas e organização de semestre;
- Área de estudante com pseudônimos e avatares;
- Horas de extensão, horas complementares e BitSão;
- Eventos, notícias, oportunidades, entidades e áreas de pesquisa;
- Cadastro restrito a e-mail institucional, com validação por e-mail.

Essas funcionalidades descrevem o **projeto local atual**, não necessariamente o que já existe nesta versão do GitHub.

## Código atualmente versionado

A implementação inicial WordPress está em:

[CCIA_site_primeira_implementacao](./CCIA_site_primeira_implementacao/)

Ela inclui um tema WordPress, o plugin inicial `ccia-core`, documentação e um arquivo Docker Compose de desenvolvimento. O [README dessa implementação](./CCIA_site_primeira_implementacao/README.md) descreve suas limitações e como executá-la.

### Executar a base histórica localmente

Requisitos: Docker Desktop com Docker Compose.

```bash
cd CCIA_site_primeira_implementacao
cp .env.example .env
# Edite .env e substitua as senhas de exemplo antes de iniciar
docker compose up -d
```

Abra `http://localhost:8080` e conclua a instalação do WordPress. Ative o tema `ccia-portal` e o plugin `ccia-core` pelo painel.

**Atenção:** esse ambiente executa somente a **implementação inicial**. Ele não inclui o conteúdo e as configurações do banco de dados atual do Studio.

## Como compartilhar com uma pessoa

- **Para revisar o código:** convide a pessoa como colaboradora deste repositório privado. Não é necessário tornar o código público.
- **Para navegar pelo site atual sem instalar nada:** no WordPress Studio, selecione o site → **Share** → **Create preview**. O Studio cria uma URL temporária, gratuita e atualizável, válida por até sete dias após a última atualização. Compartilhe a URL apenas após conferir que ela não expõe dados pessoais ou funções administrativas.
- **Para executar o WordPress integral em outra máquina:** é necessário sincronizar o tema, os plugins, os ativos autorizados e uma base de dados de demonstração sanitizada. Uma cópia do código, sozinha, não reproduz páginas e configurações armazenadas no banco.

Veja [Compartilhamento e atualização](./docs/COMPARTILHAMENTO_E_ATUALIZACAO.md).

## Segurança e privacidade

**Não versionar**: `wp-config.php`, `.env`, senhas, tokens SMTP, banco de dados real, dados pessoais de estudantes, avaliações reais ou cópias não autorizadas de provas e livros. Exportações completas do Studio devem ser revisadas e higienizadas antes da publicação em GitHub.

O repositório permanece privado por padrão enquanto a revisão técnica e a classificação de materiais não estiverem concluídas.

## Observação institucional

Projeto acadêmico do CCIA. Identidade visual, materiais e marcas devem respeitar suas autorizações de uso. O GitHub é usado para versionamento do código; não fornece, por si só, hospedagem dinâmica de WordPress/PHP/MySQL.
