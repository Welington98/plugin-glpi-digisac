# plugin-glpi-digisac

Plugin GLPI que integra o [GLPI](https://glpi-project.org/) com o [Digisac](https://digisac.com.br/) (plataforma de atendimento multicanal via WhatsApp e outros canais), permitindo:

1. **Digisac → GLPI**: criação automática de chamados a partir de novas conversas/mensagens recebidas no Digisac, com identificação do solicitante por telefone/e-mail e entidade/categoria configuráveis por contato.
2. **GLPI → Digisac**: envio de mensagens via WhatsApp quando um chamado é criado, respondido ou resolvido no GLPI, usando a fila e os modelos de notificação nativos do GLPI (Setup > Notificações) - inclui fallback para enviar direto pelo telefone do solicitante quando ainda não existe um contato correspondente no Digisac.
3. **Conversa vinculada ao chamado**: aba dedicada no chamado do GLPI com o histórico da conversa do Digisac e resposta bidirecional.
4. **Barra lateral no Digisac**: painel do GLPI embutido na própria tela de atendimento do Digisac (integração por iframe), listando todos os chamados do contato no GLPI - inclusive os que nunca passaram pelo WhatsApp.
5. **Telas de atividade**: listagem de mensagens (com status de envio) e de contatos já casados com um usuário do GLPI, com opção de sobrescrever a entidade/categoria padrão por contato.
6. **Modo "somente notificação"**: opção de desligar o recebimento/criação automática de chamados e usar o plugin só para notificar chamados existentes via WhatsApp.

Interface em português (pt_BR).

## Requisitos

- GLPI >= 11.0.0
- PHP >= 8.2
- Conta Digisac com API habilitada (URL base, token e ID da conexão/serviço) e permissão para cadastrar webhook e integrações por URL/iframe

## Instalação

```
cd /caminho/da/instalacao/glpi/plugins
git clone <url-deste-repositorio> digisac
cd digisac
composer install --no-dev -o
```

Em seguida, ative o plugin em **Configurar > Plugins** no GLPI, e configure a conexão em **Configurar > Digisac**:

- **URL base da API**, **token** e **ID da conexão (service)** do Digisac (o ID da conexão é necessário para localizar contatos por telefone e para enviar mensagens - fica nas configurações da conexão/canal do WhatsApp, no Digisac).
- **Receber e processar mensagens recebidas**: desative para usar o plugin só como notificador de saída (GLPI → WhatsApp), sem criar chamados a partir de mensagens recebidas.
- **Webhook**: copie o "segredo do webhook" e a "URL do webhook" exibidos na tela para cadastrar o webhook do lado do Digisac.
- **Barra lateral**: copie o "segredo do embed" e a "URL da barra lateral" exibidos na tela e cadastre-a no Digisac em Setup > Integrações, escolhendo **Contato - barra lateral** - isso passa a mostrar os chamados do GLPI do contato dentro da própria tela de atendimento do Digisac.
- **Mecanismo de envio (GLPI → Digisac)**: por padrão usa o modo de notificação nativo do GLPI (`outbound_mode = notification`) - o Digisac aparece como um canal próprio em **Setup > Notificações**, com fila nativa, modelos editáveis e um botão de teste de envio. Há também um modo alternativo de hooks diretos (`hooks`), mais simples e sem depender da fila/cron do GLPI.

## Desenvolvimento

```
composer install
composer test        # roda a suíte de testes unitários (PHPUnit)
composer phpcs        # padrão de código (PSR-12)
composer phpstan       # análise estática (escopo limitado às classes sem dependência do core do GLPI)
```

Os testes em `tests/Unit/` cobrem apenas lógica pura (normalização de telefone, validação de payload/URL/rate-limit do webhook) e rodam sem depender de uma instância GLPI. A validação end-to-end (webhook real, criação de chamado, resposta pelo WhatsApp, fila nativa de notificação, barra lateral) precisa de uma instância GLPI com o plugin instalado e de uma conta Digisac real configurada - e, para o webhook e a barra lateral especificamente, de uma instância publicamente alcançável pelo Digisac (não funciona a partir de um ambiente só local).

## Estrutura

Veja `setup.php`/`hook.php` para os pontos de entrada do plugin e `src/` para a implementação (cliente REST do Digisac, tratamento de webhook, sincronização de tickets/contatos, aba de conversa, modo de notificação nativo em `src/Legacy/`). As páginas públicas sem sessão do GLPI (`ajax/webhook.php` e `front/embed_contact.php`) autenticam quem chama por um segredo próprio, não por login.

Diagrama de arquitetura, modelo de dados e fluxo completo em [`ARCHITECTURE.md`](ARCHITECTURE.md).

## Licença

GPL-3.0-or-later.
