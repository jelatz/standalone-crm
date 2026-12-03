<?php

namespace App\Modules\Crm\LeadForms\Actions;

class VerifyTypeformSignatureAction
{
    public function execute(string $rawBody, ?string $signatureHeader, ?string $secret): bool
    {
        if (! is_string($secret) || $secret === '' || ! is_string($signatureHeader) || trim($signatureHeader) === '') {
            return false;
        }

        $expected = 'sha256='.base64_encode(hash_hmac('sha256', $rawBody, $secret, true));

        return hash_equals($expected, trim($signatureHeader));
    }
}
