<?php
if (!defined('ABSPATH')) { exit; }

function wplocation_countries_array() {
    // Keep the picker and lookup names identical, including names with commas.
    return array_values(wplocation_country_code_map());
}
