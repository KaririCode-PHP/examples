<?php

declare(strict_types=1);

namespace FieldGuide\Sqlite;

use FieldGuide\Arfa\Decision;
use FieldGuide\Commerce\{Charge, Settlement};
use PDO;

final readonly class Wallet implements Settlement
{
    public function __construct(private Database $db) {}

    public function collect(string $buyer, Charge $charge): Decision
    {
        try {
            return $this->db->transaction($this->purchase(...), $buyer, $charge);
        } catch (InsufficientFunds) {
            return new Decision('insufficient_funds');
        }
    }

    private function purchase(string $buyer, Charge $charge): Decision
    {
        $basket = $charge->basket;
        $prior = $this->db->query(
            'SELECT sku, units, cents FROM receipts WHERE buyer = ? AND request = ?',
            $buyer, $basket->request,
        )->fetch(PDO::FETCH_ASSOC);

        if ($prior !== false) {
            return $prior['sku'] === $basket->sku && $prior['units'] === $basket->units
                ? new Decision('replayed', $prior['cents'])
                : new Decision('conflict');
        }
        if ($charge->cents === null) {
            return new Decision('unknown_sku');
        }
        $reserved = $this->db->query(
            'UPDATE inventory SET units = units - ? WHERE sku = ? AND units >= ?',
            $basket->units, $basket->sku, $basket->units,
        );
        if ($reserved->rowCount() !== 1) {
            return new Decision('out_of_stock');
        }
        $payment = $this->db->query(
            'UPDATE wallets SET cents = cents - ? WHERE buyer = ? AND cents >= ?',
            $charge->cents, $buyer, $charge->cents,
        );
        if ($payment->rowCount() !== 1) {
            throw new InsufficientFunds();
        }
        $this->db->query(
            'INSERT INTO receipts (buyer, request, sku, units, cents) VALUES (?, ?, ?, ?, ?)',
            $buyer, $basket->request, $basket->sku, $basket->units, $charge->cents,
        );
        return new Decision('paid', $charge->cents);
    }
}
