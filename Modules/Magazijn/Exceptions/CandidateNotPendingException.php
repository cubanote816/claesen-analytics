<?php

namespace Modules\Magazijn\Exceptions;

use Illuminate\Http\JsonResponse;

/** MAG-11: the candidate was already matched, created in CAFCA or rejected: it cannot be counted or changed. */
class CandidateNotPendingException extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('candidate_not_pending');
    }

    public function report(): bool
    {
        return true; // expected conflict
    }

    public function render(): JsonResponse
    {
        return response()->json(['error' => 'candidate_not_pending', 'message' => __('magazijn.candidates.not_pending')], 409);
    }
}
