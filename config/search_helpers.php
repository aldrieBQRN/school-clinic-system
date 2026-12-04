<?php

/**
 * Search Helper Functions
 * Lets list pages find records by the IDs shown on screen, such as MED-0004 or KCCF-0013.
 */

/**
 * Match a search term that is a formatted ID ("MED-0004", "med-4", "MED4") against known prefixes.
 * $prefixColumns maps each prefix to its database column, e.g. ['VST' => 'v.visit_id', 'KCCF' => 's.student_id'].
 * Returns ['column' => ..., 'id' => ...] when the term is a formatted ID, otherwise null.
 */
function matchFormattedId($search, array $prefixColumns)
{
    foreach ($prefixColumns as $prefix => $column) {
        if (preg_match('/^\s*' . preg_quote($prefix, '/') . '\s*-?\s*0*(\d+)\s*$/i', $search, $parts)) {
            return ['column' => $column, 'id' => (int)$parts[1]];
        }
    }

    return null;
}
