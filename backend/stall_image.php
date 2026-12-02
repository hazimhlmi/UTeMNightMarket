<?php

function resolveStallImage(?string $profileImage, ?string $stallImage): string
{
    if ($profileImage && (preg_match('~^https?://~i', $profileImage)
        || is_file(__DIR__ . '/../Assets/' . $profileImage))) {
        return $profileImage;
    }

    if ($stallImage && basename($stallImage) === $stallImage) {
        return 'uploads/merchant_logos/' . $stallImage;
    }

    return $stallImage ?? '';
}
