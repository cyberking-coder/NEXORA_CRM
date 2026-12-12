<?php

declare(strict_types=1);

namespace App\Modules\Crm\Support;

use RuntimeException;

/**
 * ClamAV over clamd's INSTREAM command (D-027). `configured()` is false when CLAMAV_HOST is
 * empty; callers then record "not_configured" and never pretend the file was scanned.
 */
final class VirusScanner
{
    public function configured(): bool
    {
        return config('files.clamav.host') !== null;
    }

    /**
     * @param  resource  $stream
     * @return array{clean: bool, signature: string|null}
     */
    public function scan($stream): array
    {
        $host = (string) config('files.clamav.host');
        $port = (int) config('files.clamav.port');
        $timeout = (int) config('files.clamav.timeout');
        $socket = @stream_socket_client("tcp://{$host}:{$port}", $errno, $error, $timeout);
        if ($socket === false) {
            throw new RuntimeException("Virus scanner unreachable: {$error}");
        }
        stream_set_timeout($socket, $timeout);
        try {
            fwrite($socket, "zINSTREAM\0");
            while (! feof($stream)) {
                $chunk = fread($stream, 64 * 1024);
                if ($chunk === false || $chunk === '') {
                    break;
                }
                fwrite($socket, pack('N', strlen($chunk)).$chunk);
            }
            fwrite($socket, pack('N', 0));
            $reply = trim((string) stream_get_contents($socket), "\0\n ");
        } finally {
            fclose($socket);
        }
        if (str_ends_with($reply, 'OK')) {
            return ['clean' => true, 'signature' => null];
        }
        if (preg_match('/:\s*(.+)\s+FOUND$/', $reply, $m) === 1) {
            return ['clean' => false, 'signature' => $m[1]];
        }
        throw new RuntimeException('Virus scanner error: '.mb_substr($reply, 0, 120));
    }
}
