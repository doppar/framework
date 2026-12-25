<?php

namespace Phaseolies\Database\Entity\Query;

trait InteractsWithRowLocks
{
    /**
     * The row lock applied to the query, "update" or "share"
     *
     * @var string|null
     */
    protected ?string $lock = null;

    /**
     * Lock the selected rows for update until the transaction ends
     *
     * @return static
     */
    public function hold(): self
    {
        $this->lock = 'update';

        return $this;
    }

    /**
     * Lock the selected rows against changes until the transaction ends
     *
     * @return static
     */
    public function freeze(): self
    {
        $this->lock = 'share';

        return $this;
    }

    /**
     * Compile the row lock clause for the current driver
     *
     * @return string
     */
    protected function compileLock(): string
    {
        if ($this->lock === null) {
            return '';
        }

        return match ($this->getDriver()) {
            'mysql' => $this->lock === 'update' ? ' FOR UPDATE' : ' LOCK IN SHARE MODE',
            'pgsql' => $this->lock === 'update' ? ' FOR UPDATE' : ' FOR SHARE',
            default => '',
        };
    }
}
