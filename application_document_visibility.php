<?php

function is_bir_registration_document(array $document): bool
{
    $metadata = strtolower(implode(" ", [
        (string) ($document["requirement_key"] ?? ""),
        (string) ($document["document_label"] ?? ""),
        (string) ($document["original_name"] ?? ""),
    ]));

    return preg_match('/\bbir\b/', $metadata) === 1
        && preg_match('/\bcert(?:ificate)?\b|\bregistration\b/', $metadata) === 1;
}
