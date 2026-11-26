<?php

use RobThree\Auth\Providers\Qr\IQRCodeProvider;

/**
 * No-op QR provider for TOTP verification flows that don't need server-side QR images.
 */
class LocalNoOpQrProvider implements IQRCodeProvider
{
    public function getMimeType(): string
    {
        return 'image/png';
    }

    public function getQRCodeImage(string $qrText, int $size): string
    {
        return '';
    }
}
