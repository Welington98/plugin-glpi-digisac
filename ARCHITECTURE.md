# Arquitetura do plugin

Como uma mensagem de WhatsApp vira um chamado no GLPI, e como um chamado
respondido volta como mensagem — do webhook de entrada até a aba de
conversa dentro do ticket.

## Fluxo ponta a ponta

```mermaid
flowchart LR
    DIGI[["Digisac<br/>WhatsApp / omnichannel"]]

    subgraph IN["Inbound — Fase 1"]
        direction TB
        WH["ajax/webhook.php"]
        WC["WebhookController<br/><small>PayloadValidator + RateLimiter</small>"]
        MH["MessageCreatedHandler"]
        CM["ContactMatcher"]
        TC["TicketCreator"]
        WH --> WC --> MH --> CM --> TC
    end

    TICKET[("Ticket /<br/>ITILFollowup")]

    subgraph OUT["Outbound — Fase 2"]
        direction TB
        ON["OutboundNotifier<br/><small>outbound_mode = hooks</small>"]
        NE["NotificationEventDigisac<br/><small>outbound_mode = notification</small>"]
        DC["DigisacClient"]
        ON --> DC
        NE --> DC
    end

    subgraph UI["Conversation tab — Fase 3"]
        direction TB
        TAB["Aba Digisac<br/>na tela do Ticket"]
        SM["ajax/sendmessage.php"]
        POLL["ajax/conversation.php"]
    end

    CONF["front/config.php<br/>Config"]

    DIGI -- "POST evento" --> WH
    TC -- "cria / segue" --> TICKET
    TICKET -- "item_add / item_update" --> ON
    TICKET -. "evento nativo (opt-in)" .-> NE
    DC -- "envia mensagem" --> DIGI
    TAB -- "responde" --> SM --> TICKET
    TICKET -- "novas mensagens" --> POLL --> TAB
    CONF -.-> WC
    CONF -.-> DC

    classDef ext fill:#152238,stroke:#4cc9ff,color:#e9edf5,stroke-width:1.5px;
    classDef core fill:#1a2a1f,stroke:#3ddc84,color:#e9edf5,stroke-width:1.5px;
    classDef exp stroke-dasharray: 4 3,stroke:#ffce54,color:#e9edf5,fill:#241d10;
    class DIGI ext;
    class TICKET core;
    class NE exp;
```

- **Fluxo de entrada** (azul): mensagem no WhatsApp cria ticket ou segue uma
  conversa já aberta.
- **Núcleo GLPI** (verde): `Ticket`/`ITILFollowup`, ponto de disparo dos dois
  modos de saída.
- **Fluxo de saída** (laranja): ticket criado/respondido/resolvido dispara
  mensagem via API do Digisac.
- **Tracejado amarelo = experimental**: modo de notificação nativo do GLPI,
  ainda não validado em instância real (ver seção abaixo).

## Modelo de dados

```mermaid
erDiagram
    CONFIGS ||--o{ CONVERSATIONS : "entidade / categoria padrão"
    CONVERSATIONS ||--o{ MESSAGES : "mensagens trocadas"
    CONTACTS |o..o{ CONVERSATIONS : "cache de match (telefone/e-mail)"

    CONFIGS {
        string api_base_url
        string api_token "encrypted (GLPIKey)"
        string webhook_secret "encrypted, unique"
        string outbound_mode "hooks | notification"
    }
    CONVERSATIONS {
        int tickets_id "unique"
        string digisac_contact_id
        string phone_number
        string status "open | closed"
    }
    MESSAGES {
        string digisac_message_id "unique — idempotência"
        string direction "in | out"
        text raw_payload "auditoria"
    }
    CONTACTS {
        string digisac_contact_id "unique"
        int users_id "0 = sem match"
        string match_method "phone | email | none"
    }
```

`digisac_message_id` é único em `MESSAGES` — é a chave de idempotência que
evita processar o mesmo webhook duas vezes e também detecta o eco de
mensagens que o próprio plugin acabou de enviar (evitando loop).

## Pontos de entrada

| Endpoint | Quem chama | O que faz | Status |
|---|---|---|---|
| `ajax/webhook.php` | Digisac (servidor) | Recebe evento, valida segredo + rate limit, cria ticket ou followup | payload estimado — schema real do Digisac ainda não confirmado |
| `front/config.php` | Administrador GLPI | URL/token da API, entidade e categoria padrão, toggles de notificação | estável |
| `ajax/sendmessage.php` | Aba Digisac do ticket | Cria `ITILFollowup` público → dispara envio pelo hook existente | estável |
| `ajax/conversation.php` | Aba Digisac (polling) | Retorna mensagens novas desde o último ID visto (a cada ~7s) | estável |
| `src/Legacy/notification_event_digisac.php` | Núcleo de notificações do GLPI | Modo "WhatsApp (Digisac)" em Setup › Notifications | experimental |

## Duas formas de disparar a saída (`Config::outbound_mode`)

**`hooks` (padrão)** — `item_add`/`item_update` no `Ticket` e no
`ITILFollowup` chamam `OutboundNotifier` diretamente. Caminho coberto pelos
testes unitários e já validado.

**`notification` (experimental)** — registra um modo nativo via
`Notification_NotificationTemplate::registerMode()`, selecionável em Setup
› Notifications. Compartilha o mesmo `OutboundNotifier::sendToConversation()`,
mas ainda não testado numa instância GLPI real — só ative depois de validar.
