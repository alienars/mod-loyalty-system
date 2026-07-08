<?php

namespace LoyaltySystem\Services;

use LoyaltySystem\Repositories\EarnRateMatrixRepository;
use LoyaltySystem\Repositories\ProductGroupItemRepository;
use LoyaltySystem\Repositories\ProductGroupRepository;
use LoyaltySystem\Config\AuditEvents;
use LoyaltySystem\Services\AuditLogger;
use WHMCS\Database\Capsule;

class ProductGroupService
{
    /** @var ProductGroupRepository */
    private $groups;
    /** @var ProductGroupItemRepository */
    private $items;
    /** @var EarnRateMatrixRepository */
    private $matrix;
    /** @var AuditLogger */
    private $audit;

    public function __construct(
        ProductGroupRepository $groups,
        ProductGroupItemRepository $items,
        EarnRateMatrixRepository $matrix,
        AuditLogger $audit
    ) {
        $this->groups = $groups;
        $this->items = $items;
        $this->matrix = $matrix;
        $this->audit = $audit;
    }

    public function create(array $data)
    {
        $data = $this->normalise($data);
        $id = $this->groups->create($data);
        return $id;
    }

    public function update($id, array $data)
    {
        $existing = $this->groups->find($id);
        if (!$existing) {
            throw new \RuntimeException("Product group #{$id} not found.");
        }
        $this->groups->update($id, $this->normalise($data));
    }

    public function delete($id)
    {
        $existing = $this->groups->find($id);
        if (!$existing) {
            throw new \RuntimeException("Product group #{$id} not found.");
        }

        Capsule::connection()->transaction(function () use ($id) {
            $this->items->deleteAllForGroup($id);
            $this->matrix->deleteAllForGroup($id);
            $this->groups->delete($id);
        });
    }

    public function toggleActive($id)
    {
        $existing = $this->groups->find($id);
        if (!$existing) {
            throw new \RuntimeException("Product group #{$id} not found.");
        }
        $this->groups->setActive($id, !((int) $existing->is_active));
    }

    public function syncItems($groupId, array $selection)
    {
        $existing = $this->groups->find($groupId);
        if (!$existing) {
            throw new \RuntimeException("Product group #{$groupId} not found.");
        }
        $this->items->syncItems($groupId, $selection);
    }

    /**
     * Save the discount matrix for one product group.
     * Validates every row before any write.
     *
     * @param array<int,array{new:float,renewal:float}> $rows
     */
    public function saveMatrix($groupId, array $rows)
    {
        $existing = $this->groups->find($groupId);
        if (!$existing) {
            throw new \RuntimeException("Product group #{$groupId} not found.");
        }

        foreach ($rows as $tierId => $values) {
            $new = (float) ($values['new'] ?? 0);
            $renewal = (float) ($values['renewal'] ?? 0);
            if ($new < 0 || $new > 100) {
                throw new \InvalidArgumentException("New-order discount for tier #{$tierId} must be between 0 and 100.");
            }
            if ($renewal < 0 || $renewal > 100) {
                throw new \InvalidArgumentException("Renewal discount for tier #{$tierId} must be between 0 and 100.");
            }
        }

        $this->matrix->saveMatrix($groupId, $rows);
    }

    private function normalise(array $data)
    {
        return [
            'name' => trim((string) ($data['name'] ?? '')),
            'description' => trim((string) ($data['description'] ?? '')) ?: null,
            'is_active' => isset($data['is_active']) ? (int) (bool) $data['is_active'] : 1,
        ];
    }
}
