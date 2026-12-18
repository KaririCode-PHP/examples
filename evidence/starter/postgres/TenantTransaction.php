<?php

declare(strict_types=1);

trait TenantTransaction
{
    private function transaction(string $tenant, Closure $work): mixed
    {
        if (!preg_match('/^[a-zA-Z0-9_-]{1,64}$/D', $tenant)) {
            throw new InvalidArgumentException('Missing or invalid tenant');
        }
        $this->db->beginTransaction();
        try {
            $set = $this->db->prepare("SELECT set_config('orders.tenant', ?, true)");
            $set->execute([$tenant]);
            $result = $work();
            $this->db->commit();
            return $result;
        } catch (Throwable $failure) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $failure;
        }
    }
}
