<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Tipos de archivo de una pieza (piece_files.file_type) y los formatos admitidos en cada uno.
 * La extensión se valida contra el nombre del archivo y el MIME contra su contenido real.
 */
enum PieceFileType: string
{
    case Score = 'score';
    case Part = 'part';
    case MusicXml = 'musicxml';
    case Midi = 'midi';
    case Audio = 'audio';
    case Image = 'image';
    case Other = 'other';

    /**
     * @return list<string>
     */
    public function extensions(): array
    {
        return match ($this) {
            self::Score, self::Part => ['pdf'],
            self::MusicXml => ['musicxml', 'mxl', 'xml'],
            self::Midi => ['mid', 'midi'],
            self::Audio => ['mp3', 'wav', 'ogg', 'flac', 'm4a'],
            self::Image => ['png', 'jpg', 'jpeg', 'webp'],
            self::Other => ['pdf', 'txt'],
        };
    }

    /**
     * @return list<string>
     */
    public function mimeTypes(): array
    {
        return match ($this) {
            self::Score, self::Part => ['application/pdf'],
            self::MusicXml => [
                'application/xml',
                'text/xml',
                'application/vnd.recordare.musicxml+xml',
                'application/vnd.recordare.musicxml',
                'application/zip',
            ],
            self::Midi => ['audio/midi', 'audio/x-midi', 'audio/sp-midi'],
            self::Audio => [
                'audio/mpeg',
                'audio/mp3',
                'audio/wav',
                'audio/x-wav',
                'audio/vnd.wave',
                'audio/ogg',
                'audio/flac',
                'audio/x-flac',
                'audio/mp4',
                'audio/x-m4a',
            ],
            self::Image => ['image/png', 'image/jpeg', 'image/webp'],
            self::Other => ['application/pdf', 'text/plain'],
        };
    }
}
