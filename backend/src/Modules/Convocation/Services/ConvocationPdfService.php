<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Convocation\Services;

final class ConvocationPdfService
{
    public function generate(array $convocation): string
    {
        $lines = [
            'FST-UCC - CONVOCATION',
            '',
            'Candidat : ' . (string) ($convocation['nom'] ?? '') . ' ' . (string) ($convocation['prenom'] ?? ''),
            'Reference : ' . (string) ($convocation['numero_candidature'] ?? ''),
            'Session : ' . (string) ($convocation['session'] ?? ''),
            'Filiere : ' . (string) ($convocation['filiere'] ?? ''),
            'Numero de table : ' . (string) ($convocation['numero_table'] ?? ''),
            'Salle : ' . (string) ($convocation['salle'] ?? ''),
            'Centre d examen : ' . (string) ($convocation['centre_examen'] ?? ''),
            'Date et heure : ' . (string) ($convocation['horaire'] ?? ''),
        ];
        $stream = "BT\n/F1 14 Tf\n72 760 Td\n";
        $first = true;
        foreach ($lines as $line) {
            $safe = str_replace(
                ["\\", "(", ")", "\r", "\n"],
                ["\\\\", "\\(", "\\)", '', ''],
                $line
            );
            if (!$first) {
                $stream .= "0 -24 Td\n";
            }
            $stream .= '(' . $safe . ") Tj\n";
            $first = false;
        }
        $stream .= "ET";

        $objects = [
            "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n",
            "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n",
            "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>\nendobj\n",
            "4 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>\nendobj\n",
            "5 0 obj\n<< /Length " . strlen($stream) . " >>\nstream\n" . $stream . "\nendstream\nendobj\n",
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $object) {
            $offsets[] = strlen($pdf);
            $pdf .= $object;
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 6\n0000000000 65535 f \n";
        foreach (array_slice($offsets, 1) as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }
        $pdf .= "trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n"
            . $xref
            . "\n%%EOF";
        return $pdf;
    }
}
