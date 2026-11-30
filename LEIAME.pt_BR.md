# Assistente para a bareos-webui (resumo em português)

A documentação completa está em inglês no `README.md`.

O módulo adiciona o menu **Assistente** à bareos-webui (25.x), com as telas **Novo backup**, **Novo cliente**, **Locais de backup** e **Excluir backup**, e o menu **Usuários**. Os textos acompanham o idioma escolhido no login. A tradução em português do Brasil está em `module/Wizard/language/pt_BR.po` (compilada em `pt_BR.mo`).

## A webui inteira não traduz?

A bareos-webui 25 vem com o carregador de traduções desativado: um trecho incompatível com PHP 8 foi comentado e levou junto o `return`. Por isso nenhum arquivo de tradução é carregado, e a webui fica em inglês qualquer que seja o idioma escolhido. Para corrigir (mantém backup, pode rodar mais de uma vez, e `--revert` desfaz):

```bash
sudo sh bareos-webui-wizard-1.5.0/tools/fix-webui-translations.sh
```

Rode de novo após atualizar o pacote `bareos-webui`.

## Locais de backup

A tela **Locais de backup** mostra onde os backups são salvos: diretório, sistema de arquivos e origem do NFS, espaço livre, volumes gravados e quais jobs usam cada local. Ela também permite criar e remover locais (só o nível "visualização + criação + exclusão").

- Cada local é um diretório onde o Storage Daemon grava os volumes. O diretório é criado se não existir, desde que o usuário `bareos` tenha permissão no diretório pai.
- Para usar outro compartilhamento NFS ou disco, monte-o antes no servidor (por exemplo no `/etc/fstab`).
- Criar ou remover um local **reinicia o Storage Daemon**, por isso só é permitido quando nenhum backup está rodando.
- Um local só pode ser removido quando nenhum job o usa e não há volumes nele. Os arquivos do diretório nunca são apagados.
- No assistente, o passo "Destino" mostra o caminho de cada local em "Onde salvar".

## Usuários

O menu **Usuários** cria usuários da webui, altera o nível e a senha deles e os exclui. São três níveis:

| Nível | Perfil | Permite |
|---|---|---|
| Visualização | `webui-readonly` | ver jobs, clientes, agendamentos, volumes e logs |
| Visualização + criação | `webui-admin` | também executar jobs, restaurar e criar backups e clientes |
| Visualização + criação + exclusão | `webui-admin-wizard` | também excluir backups e gerenciar usuários |

Só usuários do último nível abrem **Usuários** e **Excluir backup**. As permissões são aplicadas pelo próprio Director, não só pelos menus. Ninguém consegue excluir ou rebaixar o próprio usuário, sempre fica pelo menos um usuário com o nível completo, e consoles com configuração personalizada (como o `bareos-mon`) aparecem na lista mas não são alterados.

## Backup de bancos de dados

No passo 2 do **Novo backup**, a opção **Bancos de dados (MySQL/MariaDB ou PostgreSQL)** faz backup dos bancos de um cliente Linux em vez de arquivos. Antes de cada execução o File Daemon (como root, no cliente) gera o dump dos bancos num diretório (padrão `/var/backups/bareos-db/<job>`), e o FileSet copia esse diretório.

- **MySQL/MariaDB:** um `<banco>.sql.gz` por banco. Conecta como root pelo socket local (padrão no Debian/Ubuntu) ou por um **arquivo de opções** no cliente (`[client]` com `user`, `password`, `host`, `port`, `chmod 600`). Restaurar: `zcat <banco>.sql.gz | mysql`.
- **PostgreSQL:** um `<banco>.dump` (formato custom) por banco e o `globals.sql.gz` com roles e tablespaces. Roda com o **usuário do sistema** (padrão `postgres`) e porta opcional. Restaurar: `pg_restore -C -d postgres <banco>.dump`.
- Sem lista de bancos, entram todos, exceto os de sistema. Se o dump falhar (banco inexistente, senha errada, servidor parado), **o job falha**.
- Opcional: apagar os dumps do cliente depois do backup. Sem isso, o último dump fica no cliente, legível só pelo root.
- Cada execução refaz o dump de tudo, então Incremental e Completo têm o mesmo tamanho: "Completo todos os dias" é a política mais simples.
- O File Daemon corta o comando de um RunScript em **1000 caracteres sem dar erro** (o job termina "OK com avisos" sem dump nenhum). Por isso o script vai compactado em base64 em vários RunScripts de até 900 caracteres; o script legível fica como comentário acima do Job, e aparece na revisão.
- Precisa de `bash`, `gzip`, `base64` e das ferramentas do banco (`mysqldump`/`mariadb-dump` ou `pg_dump`) no cliente.

## Volumes próprios

No passo 4 do assistente de novo backup, a opção **Volumes próprios para este backup** cria um pool só para o job (`<job>-pool`), com um volume (arquivo) por execução e a retenção que você escolher. Assim, ao excluir o job com os dados, os arquivos dele são apagados de verdade e o espaço em disco é liberado, sem afetar outros backups.

## Excluir backup

A tela mostra o que será removido e pede para digitar o nome do job. Há duas opções:

- **Só o job:** remove a configuração do job, e também o FileSet e o agendamento quando nenhum outro job os usa. Os backups já realizados continuam restauráveis até a retenção expirar.
- **O job e os dados:** também exclui as execuções do catálogo. Volumes usados **só** por esse job são apagados do catálogo e do disco, e o pool próprio do job (se houver) também sai. Volumes **compartilhados** com outros jobs são mantidos: as execuções saem do catálogo, mas o espaço só é liberado quando o volume for reciclado.

Para usar "o job e os dados", o perfil do usuário precisa permitir `delete` e `purge`. O perfil padrão `webui-admin` proíbe; veja a seção *Requirements* do `README.md` para criar uma cópia liberada (`webui-admin-wizard`).

## Instalação

O pacote está em `dist/` (ou em [Releases](https://github.com/sidneipereira/bareos-webui/releases)); também dá para clonar (`git clone https://github.com/sidneipereira/bareos-webui.git`) e rodar o `install.sh` de dentro dele.

```bash
tar -xzf bareos-webui-wizard-1.5.0.tar.gz
sudo apt install php-cli sudo
sudo sh bareos-webui-wizard-1.5.0/install.sh
sudo sh bareos-webui-wizard-1.5.0/tools/fix-webui-translations.sh   # opcional, veja acima
```

Recarregue a webui. **Depois de atualizar o pacote `bareos-webui`, rode o `install.sh` de novo**, porque a atualização remove o registro do módulo.

## Desinstalar

```bash
sudo rm -rf /usr/share/bareos-webui/module/Wizard /usr/local/sbin/bareos-webui-confwriter /usr/local/sbin/bareos-webui-restart-sd /etc/sudoers.d/bareos-webui-wizard
sudo sed -i "/'Wizard'/d; s/'Api',$/'Api'/" /usr/share/bareos-webui/config/application.config.php
```

## Adicionar outro idioma

Copie `module/Wizard/language/pt_BR.po` para `<idioma>.po` (por exemplo `es_ES.po`), traduza as linhas `msgstr` e compile com `msgfmt -o es_ES.mo es_ES.po`.

## Documentação do projeto

- `README.md`: documentação completa (instalação, requisitos, solução de problemas).
- `docs/ARCHITECTURE.md`: componentes, telas e permissões, protocolo do helper.
- `SECURITY.md`: modelo de privilégios e como relatar vulnerabilidades.
- `CONTRIBUTING.md`: testes, traduções e como gerar uma versão.
- `CHANGELOG.md`: mudanças por versão.

Licença: AGPL-3.0 (a mesma da bareos-webui).
