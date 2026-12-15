<?php

namespace Phaseolies\Session\Contracts;

interface StatefulSession
{
    /**
     * Turn persistence on for this request, even on a stateless path
     *
     * @return void
     */
    public function enable(): void;

    /**
     * Whether persistence was explicitly turned on for this request
     *
     * @return bool
     */
    public function isStateful(): bool;
}
