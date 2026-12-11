<?php

return [
    /**
     * A name search keeps at most this many matches. A very common word matches a third of the registry, and ordering
     * and counting all of them is a filesort over tens of thousands of rows for a page of 50. Over the cap the user is
     * asked to narrow the search (#327).
     */
    'name_match_cap' => (int) env('SEARCH_NAME_MATCH_CAP', 3000),
];
