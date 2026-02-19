<?php

declare(strict_types=1);

namespace Drupal\MinimalImporter;

/**
 * Immutable value object representing the outcome of an import operation.
 *
 * Accumulates counts for created, updated, and failed rows.
 * Row-level failures do not throw exceptions — they are recorded here.
 */
final class Result {

    private int $createdCount = 0;
    private int $updatedCount = 0;
    private int $failedCount  = 0;

    /** @var array<string, int> Map of source_id => entity_id for created rows. */
    private array $createdIds = [];

    /** @var array<string, int> Map of source_id => entity_id for updated rows. */
    private array $updatedIds = [];

    /** @var string[] Source IDs of failed rows. */
    private array $failedIds = [];

    // -------------------------------------------------------------------------
    // Named constructors for single-row results
    // -------------------------------------------------------------------------

    public static function created(string $sourceId, int $entityId): self {
        $result = new self();
        $result->createdCount  = 1;
        $result->createdIds[$sourceId] = $entityId;
        return $result;
    }

    public static function updated(string $sourceId, int $entityId): self {
        $result = new self();
        $result->updatedCount  = 1;
        $result->updatedIds[$sourceId] = $entityId;
        return $result;
    }

    public static function failure(string $sourceId): self {
        $result = new self();
        $result->failedCount  = 1;
        $result->failedIds[]  = $sourceId;
        return $result;
    }

    // -------------------------------------------------------------------------
    // Aggregation
    // -------------------------------------------------------------------------

    /**
     * Merges another Result into this one (accumulates counts).
     */
    public function merge(self $other): void {
        $this->createdCount += $other->createdCount;
        $this->updatedCount += $other->updatedCount;
        $this->failedCount  += $other->failedCount;
        $this->createdIds    = array_merge($this->createdIds, $other->createdIds);
        $this->updatedIds    = array_merge($this->updatedIds, $other->updatedIds);
        $this->failedIds     = array_merge($this->failedIds, $other->failedIds);
    }

    // -------------------------------------------------------------------------
    // Accessors
    // -------------------------------------------------------------------------

    public function created(): int {
        return $this->createdCount;
    }

    public function updated(): int {
        return $this->updatedCount;
    }

    public function failed(): int {
        return $this->failedCount;
    }

    public function processed(): int {
        return $this->createdCount + $this->updatedCount + $this->failedCount;
    }

    public function isSuccess(): bool {
        return $this->failedCount === 0 && $this->processed() > 0;
    }

    /**
     * Returns the failure rate as a float between 0.0 and 1.0.
     */
    public function failureRate(): float {
        if ($this->processed() === 0) {
            return 0.0;
        }
        return $this->failedCount / $this->processed();
    }

    /** @return string[] */
    public function failedIds(): array {
        return $this->failedIds;
    }

    public function summary(): string {
        return sprintf(
            '%d processed: %d created, %d updated, %d failed.',
            $this->processed(),
            $this->createdCount,
            $this->updatedCount,
            $this->failedCount,
        );
    }

}
