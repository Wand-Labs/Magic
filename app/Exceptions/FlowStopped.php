<?php

namespace App\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpException;

/** A process flow's check refused, in its builder's own words: shown as they are, however deep the flow. */
class FlowStopped extends HttpException
{
    public function __construct(string $message)
    {
        parent::__construct(422, $message);
    }
}
