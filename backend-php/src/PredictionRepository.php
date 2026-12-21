<?php

declare(strict_types=1);

namespace App;

use PDO;

/** Stores every prediction a user submits so results can be listed and verified later. */
final class PredictionRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param array<string,mixed> $input
     * @param array<string,mixed> $result
     * @return array<string,mixed>
     */
    public function save(int $userId, ?string $orderId, array $input, array $result, bool $happy, ?float $probability): array
    {
        $createdAt = gmdate('c');
        $stmt = $this->pdo->prepare(
            'INSERT INTO predictions (user_id, order_id, input_json, result_json, predicted_happy, happy_probability, created_at)
             VALUES (:u, :o, :i, :r, :h, :p, :c)'
        );
        $stmt->execute([
            ':u' => $userId,
            ':o' => $orderId,
            ':i' => json_encode($input, JSON_THROW_ON_ERROR),
            ':r' => json_encode($result, JSON_THROW_ON_ERROR),
            ':h' => $happy ? 1 : 0,
            ':p' => $probability,
            ':c' => $createdAt,
        ]);

        return [
            'id' => (int) $this->pdo->lastInsertId(),
            'order_id' => $orderId,
            'label' => $happy ? 'happy' : 'unhappy',
            'happy_probability' => $probability,
            'created_at' => $createdAt,
        ];
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function listForUser(int $userId, int $limit = 50): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, order_id, predicted_happy, happy_probability, created_at
             FROM predictions WHERE user_id = :u ORDER BY id DESC LIMIT :l'
        );
        $stmt->bindValue(':u', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':l', max(1, min(200, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        $items = [];
        foreach ($stmt->fetchAll() as $row) {
            $items[] = [
                'id' => (int) $row['id'],
                'order_id' => $row['order_id'],
                'label' => ((int) $row['predicted_happy']) === 1 ? 'happy' : 'unhappy',
                'happy_probability' => $row['happy_probability'] === null ? null : (float) $row['happy_probability'],
                'created_at' => (string) $row['created_at'],
            ];
        }

        return $items;
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findForUser(int $userId, int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM predictions WHERE id = :id AND user_id = :u');
        $stmt->execute([':id' => $id, ':u' => $userId]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            return null;
        }
        $input = json_decode((string) $row['input_json'], true);
        $result = json_decode((string) $row['result_json'], true);

        return [
            'id' => (int) $row['id'],
            'order_id' => $row['order_id'],
            'label' => ((int) $row['predicted_happy']) === 1 ? 'happy' : 'unhappy',
            'happy_probability' => $row['happy_probability'] === null ? null : (float) $row['happy_probability'],
            'input' => $input,
            'result' => $result,
            'created_at' => (string) $row['created_at'],
        ];
    }
}
