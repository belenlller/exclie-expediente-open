<?php

namespace Tests\Feature\Clinical\Concerns;

use ZipArchive;

/**
 * DICOM de ultrasonido 100 % sintético (sin PHI): Explicit VR Little Endian, 8x8, 8 bits, MONOCHROME2,
 * empacado en un ZIP como los que sube el expediente.
 */
trait BuildsSyntheticDicom
{
    protected function syntheticUsZip(
        string $studyUid = '1.2.826.0.1.3680043.10.999.1',
        string $seriesUid = '1.2.826.0.1.3680043.10.999.1.1',
        string $sopUid = '1.2.826.0.1.3680043.10.999.1.1.1',
    ): string {
        $el = function (int $group, int $element, string $vr, string $value): string {
            if (strlen($value) % 2 === 1) {
                $value .= in_array($vr, ['UI', 'OB', 'OW'], true) ? "\0" : ' ';
            }
            $head = pack('vv', $group, $element).$vr;

            return in_array($vr, ['OB', 'OW', 'SQ', 'UN', 'UT'], true)
                ? $head."\0\0".pack('V', strlen($value)).$value
                : $head.pack('v', strlen($value)).$value;
        };
        $us = fn (int $n) => pack('v', $n);

        $dicom = str_repeat("\0", 128).'DICM'
            .$el(0x0002, 0x0010, 'UI', '1.2.840.10008.1.2.1')
            .$el(0x0008, 0x0016, 'UI', '1.2.840.10008.5.1.4.1.1.6.1')
            .$el(0x0008, 0x0018, 'UI', $sopUid)
            .$el(0x0008, 0x0060, 'CS', 'US')
            .$el(0x0010, 0x0010, 'PN', 'SINTETICO^PRUEBA')
            .$el(0x0020, 0x000D, 'UI', $studyUid)
            .$el(0x0020, 0x000E, 'UI', $seriesUid)
            .$el(0x0028, 0x0002, 'US', $us(1))
            .$el(0x0028, 0x0004, 'CS', 'MONOCHROME2')
            .$el(0x0028, 0x0010, 'US', $us(8))
            .$el(0x0028, 0x0011, 'US', $us(8))
            .$el(0x0028, 0x0100, 'US', $us(8))
            .$el(0x0028, 0x0101, 'US', $us(8))
            .$el(0x0028, 0x0102, 'US', $us(7))
            .$el(0x0028, 0x0103, 'US', $us(0))
            .$el(0x7FE0, 0x0010, 'OW', implode('', array_map(fn ($i) => chr($i * 4), range(0, 63))));

        $zipPath = tempnam(sys_get_temp_dir(), 'rad').'.zip';
        $zip = new ZipArchive;
        $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('ESTUDIO/SERIE1/IM0001.dcm', $dicom);
        $zip->close();
        $bytes = (string) file_get_contents($zipPath);
        @unlink($zipPath);

        return $bytes;
    }
}
