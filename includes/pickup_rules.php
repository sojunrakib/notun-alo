<?php
const MIN_PICKUP_WEIGHT_KG = 6;

function pickupMeetsMinimumWeight(mixed $weight): bool {
    return is_numeric($weight) && is_finite((float)$weight) && (float)$weight >= MIN_PICKUP_WEIGHT_KG;
}
