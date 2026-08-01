# plugin-glpi-digisac

Plugin GLPI que integra o [GLPI](https://glpi-project.org/) com o [Digisac](https://digisac.com.br/) (plataforma de atendimento multicanal via WhatsApp e outros canais), permitindo:

1. **Digisac → GLPI**: criação automática de chamados a partir de novas conversas/mensagens recebidas no Digisac, com identificação do solicitante por telefone/e-mail.
2. **GLPI → Digisac**: envio de mensagens via WhatsApp ao solicitante quando um chamado é criado, respondido ou resolvido no GLPI.
3. **Conversa vinculada ao chamado**: aba dedicada no chamado do GLPI com o histórico da conversa do Digisac e resposta bidirecional.

## Requisitos

- GLPI >= 11.0.0
- PHP >= 8.2
- Conta Digisac com API habilitada (URL base + token) e permissão para configurar um webhook

## Instalação

```
cd /caminho/da/instalacao/glpi/plugins
git clone <url-deste-repositorio> digisac
cd digisac
composer install --no-dev -o
```

Em seguida, ative o plugin em **Configurar > Plugins** no GLPI, e configure a conexão em **Configurar > Digisac**:

- URL base da API (obrigatoriamente HTTPS e publicamente resolvível - endereços privados/loopback são rejeitados) e token do Digisac.
- Copie o "segredo do webhook" gerado e a "URL do webhook" exibidas na tela de configuração para cadastrar o webhook do lado do Digisac.
- **Mecanismo de envio (GLPI → Digisac)**: por padrão usa hooks diretos (`outbound_mode = hooks`, já validado). Há também um modo experimental (`notification`) que registra um canal "WhatsApp (Digisac)" no sistema nativo de notificações do GLPI (Setup > Notifications) - não testado contra uma instância real ainda; só ative depois de validar.

## Desenvolvimento

```
composer install
composer test        # roda a suíte de testes unitários (PHPUnit)
composer phpcs        # padrão de código (PSR-12)
composer phpstan       # análise estática (escopo limitado às classes sem dependência do core do GLPI)
```

Os testes em `tests/Unit/` cobrem apenas lógica pura (normalização de telefone, validação de payload/URL/rate-limit do webhook) e rodam sem depender de uma instância GLPI. A validação end-to-end (webhook real, criação de chamado, resposta pelo WhatsApp, modo de notificação nativo) precisa de uma instância GLPI com o plugin instalado e de uma conta Digisac real configurada.

## Estrutura

Veja `setup.php`/`hook.php` para os pontos de entrada do plugin e `src/` para a implementação (cliente REST do Digisac, tratamento de webhook, sincronização de tickets/contatos, aba de conversa).

Diagrama de arquitetura, modelo de dados e fluxo completo em [`ARCHITECTURE.md`](ARCHITECTURE.md).

## Licença

GPL-3.0-or-later.
