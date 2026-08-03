<?php

namespace GlpiPlugin\Digisac\CronTask;

use CronTask;
use GlpiPlugin\Digisac\Client\DigisacApiException;
use GlpiPlugin\Digisac\Client\DigisacClient;
use GlpiPlugin\Digisac\Config;
use GlpiPlugin\Digisac\Conversation;
use GlpiPlugin\Digisac\Message;

/**
 * Hourly cron task retrying outbound Digisac messages that previously
 * failed to send (e.g. transient network/API errors).
 */
class RetrySender
{
    private const MAX_ATTEMPTS_PER_RUN = 50;

    public static function cronInfo(string $name): array
    {
        return [
            'description' => __('Retry sending failed outbound Digisac messages', 'digisac'),
        ];
    }

    public static function cronDigisacretrysender(CronTask $task): int
    {
        global $DB;

        $config = Config::getConfig();
        if (!$config['is_active'] || empty($config['api_base_url'])) {
            return 0;
        }

        $client = new DigisacClient($config['api_base_url'], $config['api_token']);
        $retried = 0;

        $iterator = $DB->request([
            'FROM'  => Message::getTable(),
            'WHERE' => [
                'direction' => Message::DIRECTION_OUT,
                'status'    => Message::STATUS_FAILED,
            ],
            'ORDER' => 'id ASC',
            'LIMIT' => self::MAX_ATTEMPTS_PER_RUN,
        ]);

        foreach ($iterator as $row) {
            $conversation = self::getConversation((int) $row['plugin_digisac_conversations_id']);
            if ($conversation === null) {
                continue;
            }

            $message = new Message();

            try {
                if (!empty($conversation['digisac_contact_id'])) {
                    $response = $client->sendTextMessage($conversation['digisac_contact_id'], $row['content']);
                } else {
                    $response = $client->sendTextMessageToNumber(
                        $conversation['digisac_connection_id'] ?? $config['service_id'],
                        $conversation['phone_number'],
                        $row['content']
                    );
                }
                $message->update([
                    'id'                  => $row['id'],
                    'status'              => Message::STATUS_SENT,
                    'digisac_message_id'  => $response['id'] ?? $row['digisac_message_id'],
                    'error'               => '',
                ]);
            } catch (DigisacApiException $e) {
                $message->update([
                    'id'    => $row['id'],
                    'error' => $e->getMessage(),
                ]);
            }

            $retried++;
        }

        $task->addVolume($retried);

        return $retried > 0 ? 1 : 0;
    }

    private static function getConversation(int $conversationId): ?array
    {
        global $DB;

        $iterator = $DB->request([
            'FROM'  => Conversation::getTable(),
            'WHERE' => ['id' => $conversationId],
            'LIMIT' => 1,
        ]);

        foreach ($iterator as $row) {
            return $row;
        }

        return null;
    }
}
