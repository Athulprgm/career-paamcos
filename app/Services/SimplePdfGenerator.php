<?php

namespace App\Services;

/**
 * Lightweight zero-dependency PDF 1.4 generator for tabular reports & ledger statements.
 * Produces valid binary PDF documents using built-in Helvetica & Helvetica-Bold fonts.
 */
class SimplePdfGenerator
{
    /**
     * Generate a landscape A4 PDF containing title, metadata, and a multi-page table.
     *
     * @param  array<int, string>  $headers
     * @param  array<int, array<int, string>>  $rows
     * @param  array<string, string>  $meta
     */
    public function generateTablePdf(
        string $title,
        string $subtitle,
        array $headers,
        array $rows,
        array $meta = []
    ): string {
        // Landscape A4: 841.89 x 595.28 pt
        $pageW = 841.89;
        $pageH = 595.28;
        $marginX = 32.0;
        $usableW = $pageW - ($marginX * 2);

        $colCount = max(1, count($headers));
        $colW = $usableW / $colCount;

        $pagesContent = [];
        $currentStream = '';
        $y = $pageH - 36.0;

        $drawPageHeader = function (bool $isFirstPage) use (
            &$currentStream,
            &$y,
            $pageW,
            $pageH,
            $marginX,
            $usableW,
            $title,
            $subtitle,
            $meta,
            $headers,
            $colW
        ): void {
            $y = $pageH - 36.0;
            // Brand header bar
            $currentStream .= "0.078 0.325 0.176 rg\n";
            $currentStream .= sprintf("%.2f %.2f %.2f %.2f re f\n", $marginX, $y - 26, $usableW, 30);
            $currentStream .= "1 1 1 rg\n";
            $currentStream .= $this->textCmd('F2', 13, $marginX + 10, $y - 11, $this->sanitizeAscii($title));
            $currentStream .= $this->textCmd('F1', 8.5, $marginX + 10, $y - 22, $this->sanitizeAscii($subtitle));
            $currentStream .= $this->textCmd('F1', 8, $pageW - $marginX - 150, $y - 16, 'Generated: '.now()->format('d M Y H:i'));
            $y -= 36.0;

            if ($isFirstPage && ! empty($meta)) {
                $metaParts = [];
                foreach ($meta as $k => $v) {
                    $metaParts[] = $this->sanitizeAscii("{$k}: {$v}");
                }
                $metaLine = implode('   |   ', $metaParts);
                $currentStream .= "0.2 0.25 0.3 rg\n";
                $currentStream .= $this->textCmd('F1', 8.5, $marginX, $y, $this->truncate($metaLine, 145));
                $y -= 16.0;
            }

            // Table header row
            $currentStream .= "0.92 0.95 0.93 rg\n";
            $currentStream .= sprintf("%.2f %.2f %.2f %.2f re f\n", $marginX, $y - 16, $usableW, 18);
            $currentStream .= "0.75 0.8 0.77 RG 0.5 w\n";
            $currentStream .= sprintf("%.2f %.2f %.2f %.2f re S\n", $marginX, $y - 16, $usableW, 18);
            $currentStream .= "0.06 0.09 0.16 rg\n";

            $maxChars = max(6, (int) floor(($colW - 8) / 4.6));
            foreach ($headers as $idx => $hdr) {
                $tx = $marginX + ($idx * $colW) + 4;
                $currentStream .= $this->textCmd('F2', 8, $tx, $y - 11, $this->truncate($this->sanitizeAscii((string) $hdr), $maxChars));
            }
            $y -= 18.0;
        };

        $drawPageHeader(true);
        $maxChars = max(6, (int) floor(($colW - 8) / 4.4));

        if (empty($rows)) {
            $currentStream .= "0.35 0.4 0.45 rg\n";
            $currentStream .= $this->textCmd('F1', 9.5, $marginX + 8, $y - 18, 'No records found matching the selected filters.');
        } else {
            foreach ($rows as $rowIndex => $row) {
                if ($y < 46.0) {
                    $pagesContent[] = $currentStream;
                    $currentStream = '';
                    $drawPageHeader(false);
                }

                if ($rowIndex % 2 === 1) {
                    $currentStream .= "0.975 0.985 0.98 rg\n";
                    $currentStream .= sprintf("%.2f %.2f %.2f %.2f re f\n", $marginX, $y - 15, $usableW, 16);
                }

                $currentStream .= "0.88 0.91 0.89 RG 0.3 w\n";
                $currentStream .= sprintf("%.2f %.2f m %.2f %.2f l S\n", $marginX, $y - 15, $marginX + $usableW, $y - 15);
                $currentStream .= "0.1 0.14 0.2 rg\n";

                for ($c = 0; $c < $colCount; $c++) {
                    $cell = isset($row[$c]) ? (string) $row[$c] : '-';
                    $tx = $marginX + ($c * $colW) + 4;
                    $currentStream .= $this->textCmd('F1', 7.8, $tx, $y - 11, $this->truncate($this->sanitizeAscii($cell), $maxChars));
                }

                $y -= 16.0;
            }
        }

        $pagesContent[] = $currentStream;

        return $this->assemblePdf($pagesContent, $pageW, $pageH);
    }

    /**
     * @param  array<int, string>  $pagesContent
     */
    private function assemblePdf(array $pagesContent, float $pageW, float $pageH): string
    {
        $objects = [];
        // 1: Catalog, 2: Pages, 3: F1 Helvetica, 4: F2 Helvetica-Bold
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>';

        $pageObjIds = [];
        $nextId = 5;

        foreach ($pagesContent as $idx => $stream) {
            $pageCount = count($pagesContent);
            $footer = "0.45 0.5 0.55 rg\n".$this->textCmd('F1', 7.5, 32, 18, 'Pristine Agro and Allied Multistate Co-operative Society Ltd. | MSCS/CR/1725/2026').
                $this->textCmd('F1', 7.5, $pageW - 95, 18, 'Page '.($idx + 1).' of '.$pageCount);
            $fullStream = $stream.$footer;

            $contentId = $nextId++;
            $pageId = $nextId++;
            $pageObjIds[] = $pageId;

            $objects[$contentId] = '<< /Length '.strlen($fullStream)." >>\nstream\n".$fullStream."\nendstream";
            $objects[$pageId] = sprintf(
                '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2f %.2f] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>',
                $pageW,
                $pageH,
                $contentId
            );
        }

        $kidsStr = implode(' ', array_map(fn (int $id): string => "{$id} 0 R", $pageObjIds));
        $objects[2] = "<< /Type /Pages /Kids [ {$kidsStr} ] /Count ".count($pageObjIds).' >>';

        ksort($objects);

        $pdf = "%PDF-1.4\n";
        $offsets = [0 => 0];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $maxId = max(array_keys($objects));
        $pdf .= "xref\n0 ".($maxId + 1)."\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i <= $maxId; $i++) {
            $off = $offsets[$i] ?? 0;
            $pdf .= sprintf("%010d 00000 n \n", $off);
        }

        $pdf .= "trailer\n<< /Size ".($maxId + 1)." /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF";

        return $pdf;
    }

    private function textCmd(string $font, float $size, float $x, float $y, string $text): string
    {
        $escaped = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);

        return sprintf("BT /%s %.2f Tf %.2f %.2f Td (%s) Tj ET\n", $font, $size, $x, $y, $escaped);
    }

    private function sanitizeAscii(string $value): string
    {
        $value = str_replace(['₹', '—', '–', '•'], ['Rs. ', '-', '-', '|'], $value);
        $clean = preg_replace('/[^\x20-\x7E]/', ' ', $value);

        return trim((string) preg_replace('/\s+/', ' ', (string) $clean));
    }

    private function truncate(string $value, int $max): string
    {
        if (strlen($value) <= $max) {
            return $value;
        }

        return substr($value, 0, max(1, $max - 3)).'...';
    }
}
