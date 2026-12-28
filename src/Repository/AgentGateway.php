<?php
declare(strict_types=1);

namespace App\Repository;

use PDO;

final class AgentGateway
{
    public function __construct(private PDO $pdo) {}

    // O horário semanal escreve na tabela dos horários: quem procura vagas precisa primeiro de as repor
    public function weeklyRules(): AvailabilityGateway
    {
        return new AvailabilityGateway($this->pdo);
    }

    public function latestConversationId(int $userId): ?int
    {
        $stmt = $this->pdo->prepare(
            'SELECT id FROM conversations WHERE user_id = :uid ORDER BY id DESC LIMIT 1'
        );
        $stmt->execute(['uid' => $userId]);
        $id = $stmt->fetchColumn();

        return $id === false ? null : (int) $id;
    }

    public function createConversation(int $userId): int
    {
        $stmt = $this->pdo->prepare('INSERT INTO conversations (user_id) VALUES (:uid)');
        $stmt->execute(['uid' => $userId]);

        return (int) $this->pdo->lastInsertId();
    }

    /** @return array[] the last $limit messages, oldest first */
    public function messages(int $conversationId, int $limit): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT role, content, proposal, created_at FROM (
                 SELECT id, role, content, proposal, created_at FROM messages
                 WHERE conversation_id = :cid ORDER BY id DESC LIMIT :n
             ) t ORDER BY id'
        );
        $stmt->bindValue('cid', $conversationId, PDO::PARAM_INT);
        $stmt->bindValue('n', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    public function addMessage(int $conversationId, string $role, string $content, ?string $proposal): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO messages (conversation_id, role, content, proposal)
             VALUES (:cid, :role, :content, :proposal)'
        );
        $stmt->execute([
            'cid'      => $conversationId,
            'role'     => $role,
            'content'  => $content,
            'proposal' => $proposal,
        ]);
    }

    // Uses the database clock, the same one that filled created_at
    public function countUserMessagesLastHour(int $userId): int
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM messages m
             JOIN conversations c ON c.id = m.conversation_id
             WHERE c.user_id = :uid AND m.role = 'user'
               AND m.created_at > (NOW() - INTERVAL 1 HOUR)"
        );
        $stmt->execute(['uid' => $userId]);

        return (int) $stmt->fetchColumn();
    }

    // Approved and active professionals only. Filters are optional.
    public function findProfessionals(?string $trade, ?string $city): array
    {
        $sql = "SELECT u.id, u.name, t.name AS trade, p.city
                FROM professionals p
                JOIN users u  ON u.id = p.user_id
                JOIN trades t ON t.id = p.trade_id
                WHERE p.verification_status = 'aprovado' AND u.is_active = 1";
        $params = [];

        if ($trade !== null) {
            $sql .= ' AND t.name LIKE :trade';
            $params['trade'] = '%' . addcslashes($trade, '%_\\') . '%';
        }
        if ($city !== null) {
            $sql .= ' AND p.city LIKE :city';
            $params['city'] = '%' . addcslashes($city, '%_\\') . '%';
        }

        $stmt = $this->pdo->prepare($sql . ' ORDER BY u.name LIMIT 10');
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    // Future slots with no live booking
    public function freeSlots(int $professionalId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT t.id, t.starts_at, t.ends_at FROM timeslots t
             WHERE t.professional_id = :pid AND t.type = 'disponivel'
               AND t.starts_at > UTC_TIMESTAMP()
               AND NOT EXISTS (
                   SELECT 1 FROM bookings b
                   WHERE b.timeslot_id = t.id AND b.status NOT IN ('cancelada', 'recusada')
               )
             ORDER BY t.starts_at LIMIT 10"
        );
        $stmt->execute(['pid' => $professionalId]);

        return $stmt->fetchAll();
    }

    // One free slot of an approved professional, or null. Used to validate a proposal.
    public function freeSlot(int $timeslotId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT t.id, t.professional_id, t.starts_at, t.ends_at, u.name AS professional_name
             FROM timeslots t
             JOIN professionals p ON p.user_id = t.professional_id
             JOIN users u         ON u.id = t.professional_id
             WHERE t.id = :id AND t.type = 'disponivel' AND t.starts_at > UTC_TIMESTAMP()
               AND p.verification_status = 'aprovado' AND u.is_active = 1
               AND NOT EXISTS (
                   SELECT 1 FROM bookings b
                   WHERE b.timeslot_id = t.id AND b.status NOT IN ('cancelada', 'recusada')
               )"
        );
        $stmt->execute(['id' => $timeslotId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }
}