<?php

/**
 * M09 Brokerage operating switches.
 */
return [
    /**
     * FR-ADM-03: hand each new inquiry to the follow-up staff member with the
     * fewest open inquiries. Off by default, which keeps the manual queue:
     * a holder of `inquiries.assign` assigns every new inquiry. A recontact on
     * an open inquiry never changes its assignee.
     */
    'auto_assign_inquiries' => (bool) env('INSIDE_BROKERAGE_AUTO_ASSIGN_INQUIRIES', false),
];
