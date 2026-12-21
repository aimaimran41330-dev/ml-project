<?php

declare(strict_types=1);

namespace App;

/** Read-only catalog of research-dataset orders loaded from a CSV file. */
final class OrderCatalog
{
    private const INT_COLUMNS = [
        'product_weight_g', 'product_length_cm', 'product_height_cm', 'product_width_cm',
        'payment_installments', 'delivery_days', 'estimated_days', 'purchase_month', 'happy',
    ];
    private const FLOAT_COLUMNS = ['price', 'freight_value', 'payment_value'];

    /** @var list<array<string,mixed>> */
    private array $orders = [];
    private string $source = 'none';

    /**
     * Use dataset/sample_orders.csv (processed Olist sample) when present,
     * otherwise fall back to the clearly labelled synthetic dataset/demo_orders.csv.
     */
    public static function fromDirectory(string $dir): self
    {
        $catalog = new self();
        foreach (['sample_orders.csv', 'demo_orders.csv'] as $name) {
            $path = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . $name;
            if (is_file($path)) {
                $catalog->load($path);
                $catalog->source = $name;
                break;
            }
        }

        return $catalog;
    }

    public function source(): string
    {
        return $this->source;
    }

    private function load(string $path): void
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return;
        }
        $header = fgetcsv($handle, null, ',', '"', '\\');
        if (!is_array($header)) {
            fclose($handle);

            return;
        }
        $header = array_map(static fn ($h): string => trim((string) $h), $header);
        while (($row = fgetcsv($handle, null, ',', '"', '\\')) !== false) {
            if (count($row) !== count($header)) {
                continue;
            }
            $record = array_combine($header, array_map(static fn ($v): string => (string) $v, $row));
            foreach ($record as $key => $value) {
                if (in_array($key, self::INT_COLUMNS, true)) {
                    $record[$key] = (int) $value;
                } elseif (in_array($key, self::FLOAT_COLUMNS, true)) {
                    $record[$key] = (float) $value;
                }
            }
            $this->orders[] = $record;
        }
        fclose($handle);
    }

    /**
     * @return array{items:list<array<string,mixed>>, total:int, page:int, per_page:int, dataset:string}
     */
    public function page(int $page, int $perPage, ?string $state = null, ?string $status = null): array
    {
        $page = max(1, $page);
        $perPage = min(100, max(1, $perPage));
        $filtered = array_values(array_filter(
            $this->orders,
            static fn (array $o): bool => ($state === null || ($o['customer_state'] ?? null) === $state)
                && ($status === null || ($o['order_status'] ?? null) === $status),
        ));

        return [
            'items' => array_slice($filtered, ($page - 1) * $perPage, $perPage),
            'total' => count($filtered),
            'page' => $page,
            'per_page' => $perPage,
            'dataset' => $this->source,
        ];
    }

    /**
     * @return array<string,mixed>|null
     */
    public function find(string $orderId): ?array
    {
        foreach ($this->orders as $order) {
            if (($order['order_id'] ?? null) === $orderId) {
                return $order;
            }
        }

        return null;
    }
}
