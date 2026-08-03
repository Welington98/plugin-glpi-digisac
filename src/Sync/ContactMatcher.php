<?php

namespace GlpiPlugin\Digisac\Sync;

use GlpiPlugin\Digisac\Contact;
use GlpiPlugin\Digisac\Util\PhoneNumber;
use User;

/**
 * Matches a Digisac contact (phone/email) to an existing GLPI User, caching
 * the result in glpi_plugin_digisac_contacts to avoid repeating the lookup
 * on every message of an already-known contact.
 */
class ContactMatcher
{
    /**
     * @return array{
     *   users_id:int,
     *   match_method:string,
     *   entities_id_override:?int,
     *   itilcategories_id_override:?int,
     *   users_entities_id:?int,
     * }
     */
    public function match(string $digisacContactId, ?string $phone, ?string $email): array
    {
        $cached = Contact::getByDigisacContactId($digisacContactId);
        if ($cached !== null) {
            $usersId = (int) $cached['users_id'];

            return [
                'users_id'                   => $usersId,
                'match_method'               => $cached['match_method'],
                'entities_id_override'       => $cached['entities_id_override'] !== null
                    ? (int) $cached['entities_id_override']
                    : null,
                'itilcategories_id_override' => $cached['itilcategories_id_override'] !== null
                    ? (int) $cached['itilcategories_id_override']
                    : null,
                'users_entities_id'          => $this->getUserEntitiesId($usersId),
            ];
        }

        $result = $this->lookup($phone, $email);

        $contact = new Contact();
        $contact->add([
            'digisac_contact_id' => $digisacContactId,
            'phone_number'       => $phone !== null ? PhoneNumber::normalize($phone) : null,
            'email'              => $email,
            'users_id'           => $result['users_id'],
            'match_method'       => $result['match_method'],
            // entities_id_override / itilcategories_id_override intentionally
            // omitted: the column DEFAULT NULL applies, meaning "no override
            // yet" until an admin sets one from front/contact.php.
        ]);

        return $result + [
            'entities_id_override'       => null,
            'itilcategories_id_override' => null,
            'users_entities_id'          => $this->getUserEntitiesId($result['users_id']),
        ];
    }

    /**
     * The matched GLPI user's own default entity (Administration > Users >
     * "Default entity"), resolved fresh on every call rather than cached on
     * the Contact row, since a user's entity can change independently of
     * their Digisac contact match.
     */
    private function getUserEntitiesId(int $usersId): ?int
    {
        if ($usersId <= 0) {
            return null;
        }

        $user = new User();
        if (!$user->getFromDB($usersId)) {
            return null;
        }

        return (int) $user->fields['entities_id'];
    }

    /**
     * @return array{users_id:int, match_method:string}
     */
    private function lookup(?string $phone, ?string $email): array
    {
        global $DB;

        if ($phone !== null && ($normalized = PhoneNumber::normalize($phone)) !== null) {
            $iterator = $DB->request([
                'FROM'  => User::getTable(),
                'WHERE' => [
                    'OR' => [
                        'phone'  => ['LIKE', '%' . $normalized . '%'],
                        'phone2' => ['LIKE', '%' . $normalized . '%'],
                        'mobile' => ['LIKE', '%' . $normalized . '%'],
                    ],
                ],
                'LIMIT' => 1,
            ]);

            foreach ($iterator as $row) {
                return ['users_id' => (int) $row['id'], 'match_method' => Contact::MATCH_PHONE];
            }
        }

        if ($email !== null && $email !== '') {
            $user = new User();
            $usersId = $user->getFromDBbyEmail($email) ? (int) $user->getID() : 0;
            if ($usersId > 0) {
                return ['users_id' => $usersId, 'match_method' => Contact::MATCH_EMAIL];
            }
        }

        return ['users_id' => 0, 'match_method' => Contact::MATCH_NONE];
    }
}
