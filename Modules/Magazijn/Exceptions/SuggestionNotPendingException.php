<?php

namespace Modules\Magazijn\Exceptions;

use Illuminate\Http\JsonResponse;

/** MAG-21: the suggestion was already entered, rejected or filled by the CAFCA copy. */
class SuggestionNotPendingException extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('suggestion_not_pending');
    }

    public function report(): bool
    {
        return true; // expected conflict
    }

    public function render(): JsonResponse
    {
        return response()->json(['error' => 'suggestion_not_pending', 'message' => __('magazijn.suggestions.not_pending')], 409);
    }
}
