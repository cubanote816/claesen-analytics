<?php

return [
    // A malfunction has a validated cycle (KNX-56); this is the 422 when a step is skipped.
    'transition_invalid' => 'Dieser Störungsübergang ist nicht zulässig (:from → :to).',
    'status_not_for_lifecycle' => 'Dieser Status gehört nicht zu dieser Konfliktart.',
];
