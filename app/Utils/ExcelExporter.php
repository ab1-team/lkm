<?php

namespace App\Utils;

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Font;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ExcelExporter
{
    private $spreadsheet;

    private $sheet;

    private $currentRow = 1;

    /**
     * Header yang wajib dipaksa menjadi teks (bukan angka).
     *
     * NIK/KTP/Identitas 16 digit akan dibulatkan Excel menjadi 0 pada digit
     * ke-16 karena batas presisi IEEE 754 hanya 15 digit signifikan.
     * Loan ID & CIF/no. anggota juga harus dipertahankan persis.
     */
    private const TEXT_COLUMNS = [
        'nik', 'no nik', 'no ktp', 'no identitas', 'nomor identitas', 'nomor ktp',
        'loan id', 'loanid', 'public id', 'id pinjaman',
        'cif', 'no anggota', 'nomor anggota', 'nomor rekening', 'no rekening',
        'id debitur', 'kode anggota',
        'nomor kk', 'no kk', 'telpon', 'telepon', 'no telp', 'kode kelompok',
    ];

    public function __construct()
    {
        $this->spreadsheet = new Spreadsheet();
        $this->sheet = $this->spreadsheet->getActiveSheet();
    }

    /**
     * Parse HTML dan konversi ke native Excel
     */
    public function fromHtml(string $html): self
    {
        // Ambil hanya konten dalam <main>...</main>.
        // Jangan pakai regex lazy .*? karena HTML laporan besar (mis. daftar
        // penduduk ribuan baris) melampaui pcre.backtrack_limit dan membuat
        // ekstraksi gagal diam-diam.
        if (preg_match('/<main\b[^>]*>/i', $html, $matches, PREG_OFFSET_CAPTURE)) {
            $start = $matches[0][1] + strlen($matches[0][0]);
            $end = strripos($html, '</main>');
            if ($end !== false && $end > $start) {
                $html = substr($html, $start, $end - $start);
            }
        }

        // Parse HTML dengan DOMDocument
        $dom = new \DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        libxml_clear_errors();

        // Proses semua elemen secara berurutan (tabel, div, teks)
        $body = $dom->getElementsByTagName('body')->item(0);
        if ($body) {
            $this->processNodes($body);
        }

        return $this;
    }

    /**
     * Proses semua node secara berurutan
     */
    private function processNodes(\DOMElement $parent): void
    {
        foreach ($parent->childNodes as $node) {
            // Handle DOMText langsung (contoh: teks di dalam <li> tanpa wrapper)
            if ($node instanceof \DOMText) {
                $text = trim($node->textContent);
                if (! empty($text)) {
                    $maxCols = $this->sheet->getHighestColumn()
                        ? \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($this->sheet->getHighestColumn())
                        : 8;
                    $this->sheet->setCellValueByColumnAndRow(1, $this->currentRow, $text);
                    if ($maxCols > 1) {
                        $endCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($maxCols);
                        $this->sheet->mergeCells('A'.$this->currentRow.':'.$endCol.$this->currentRow);
                    }
                    $this->sheet->getCellByColumnAndRow(1, $this->currentRow)->getStyle()->getFont()->setName('Arial')->setSize(11);
                    $this->currentRow++;
                }

                continue;
            }

            if (! ($node instanceof \DOMElement)) {
                continue;
            }

            $tagName = strtolower($node->tagName);

            if ($tagName === 'table') {
                // Skip nested table (parent adalah td/th)
                $parentTag = strtolower($node->parentNode->tagName);
                if (in_array($parentTag, ['td', 'th'])) {
                    continue;
                }
                if ($node->parentNode->parentNode instanceof \DOMElement) {
                    $grandparentTag = strtolower($node->parentNode->parentNode->tagName);
                    if (in_array($grandparentTag, ['td', 'th'])) {
                        continue;
                    }
                }

                // Parse tabel utama
                $table = $this->parseTableElement($node);
                if (! empty($table['rows'])) {
                    $this->writeTable($table);
                    $this->currentRow++;
                }
            } elseif (in_array($tagName, ['div', 'p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6'])) {
                // Cek apakah elemen ini mengandung tabel descendant
                if ($this->hasDescendantTable($node)) {
                    // Jika ada tabel, recurse ke children agar tabel ditemukan
                    $this->processNodes($node);
                } else {
                    // Tulis div/p/heading sebagai baris teks
                    $text = trim($this->getInnerHTML($node));
                    if (! empty($text)) {
                        // Hitung maxCols dari tabel sebelumnya
                        $maxCols = $this->sheet->getHighestColumn()
                            ? \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($this->sheet->getHighestColumn())
                            : 8;

                        // Cek apakah right-aligned (seperti "Kode Akun")
                        $isRightAlign = false;
                        $styleAttr = $node->getAttribute('style');
                        $alignAttr = $node->getAttribute('align');

                        if ($alignAttr === 'right'
                            || stripos($styleAttr, 'text-align:right') !== false
                            || stripos($styleAttr, 'text-align: right') !== false
                            || stripos($styleAttr, 'text-align : right') !== false) {
                            $isRightAlign = true;
                        }

                        // Cek juga parent node untuk style
                        if (! $isRightAlign && $node->parentNode instanceof \DOMElement) {
                            $parentStyle = $node->parentNode->getAttribute('style');
                            if (stripos($parentStyle, 'text-align:right') !== false
                                || stripos($parentStyle, 'text-align: right') !== false) {
                                $isRightAlign = true;
                            }
                        }

                        if ($isRightAlign) {
                            // Right-aligned: tulis di kolom terakhir, merge dari tengah
                            $startCol = max(1, $maxCols - 3); // Mulai dari kolom ke-5 (dari 8)
                            $this->sheet->setCellValueByColumnAndRow($startCol, $this->currentRow, $text);
                            if ($maxCols > $startCol) {
                                $startColLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($startCol);
                                $endColLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($maxCols);
                                $this->sheet->mergeCells($startColLetter.$this->currentRow.':'.$endColLetter.$this->currentRow);
                            }
                            $this->sheet->getCellByColumnAndRow($startCol, $this->currentRow)->getStyle()->getAlignment()
                                ->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT);
                        } else {
                            // Default: tulis di kolom A, merge full width
                            $this->sheet->setCellValueByColumnAndRow(1, $this->currentRow, $text);
                            if ($maxCols > 1) {
                                $endCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($maxCols);
                                $this->sheet->mergeCells('A'.$this->currentRow.':'.$endCol.$this->currentRow);
                            }
                        }

                        // Style font
                        $font = $this->sheet->getCellByColumnAndRow($isRightAlign ? $startCol : 1, $this->currentRow)->getStyle()->getFont();
                        $font->setName('Arial');

                        if ($tagName === 'h1') {
                            $font->setSize(18)->setBold(true);
                        } elseif ($tagName === 'h2') {
                            $font->setSize(16)->setBold(true);
                        } elseif ($tagName === 'h3') {
                            $font->setSize(14)->setBold(true);
                        } elseif (strpos($this->getInnerHTML($node), '<b') !== false || strpos($this->getInnerHTML($node), '<strong') !== false) {
                            $font->setSize(11)->setBold(true);
                        } else {
                            $font->setSize(11);
                        }

                        // Alignment center untuk heading
                        if (in_array($tagName, ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'])) {
                            $this->sheet->getCellByColumnAndRow(1, $this->currentRow)->getStyle()->getAlignment()
                                ->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
                        }

                        $this->currentRow++;
                    }
                }
            } elseif (in_array($tagName, ['ol', 'ul', 'li'])) {
                // Recurse ke children untuk list tags
                // (list items bisa mengandung tabel, div, teks, dll)
                $this->processNodes($node);
            }
            // Tag lain (span, header, main, body, dll) diabaikan
        }
    }

    /**
     * Cek apakah elemen punya descendant <table>
     */
    private function hasDescendantTable(\DOMElement $node): bool
    {
        foreach ($node->childNodes as $child) {
            if ($child instanceof \DOMElement) {
                if (strtolower($child->tagName) === 'table') {
                    return true;
                }
                if ($this->hasDescendantTable($child)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Parse HTML tables ke array - hanya tabel utama (bukan nested)
     */
    private function parseTables(string $html): array
    {
        $tables = [];

        // Gunakan DOMDocument untuk parse HTML
        $dom = new \DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        libxml_clear_errors();

        // Cari hanya tabel yang parent-nya BUKAN td/th/td
        $tableElements = $dom->getElementsByTagName('table');

        foreach ($tableElements as $tableEl) {
            $parentTag = strtolower($tableEl->parentNode->tagName);
            // Skip nested table (parent adalah td, th, atau tabel lain)
            if (in_array($parentTag, ['td', 'th'])) {
                continue;
            }
            // Cek juga apakah parent-nya adalah elemen dalam tabel
            if ($tableEl->parentNode->parentNode instanceof \DOMElement) {
                $grandparentTag = strtolower($tableEl->parentNode->parentNode->tagName);
                if (in_array($grandparentTag, ['td', 'th'])) {
                    continue;
                }
            }

            $table = $this->parseTableElement($tableEl);
            if (! empty($table['rows'])) {
                $tables[] = $table;
            }
        }

        return $tables;
    }

    /**
     * Parse satu tabel - flatten nested tables
     */
    private function parseTableElement(\DOMElement $tableEl): array
    {
        $rows = [];

        foreach ($tableEl->childNodes as $node) {
            if ($node instanceof \DOMElement) {
                $tagName = strtolower($node->tagName);

                if ($tagName === 'thead' || $tagName === 'tbody' || $tagName === 'tfoot') {
                    foreach ($node->childNodes as $child) {
                        if ($child instanceof \DOMElement && strtolower($child->tagName) === 'tr') {
                            $rows = array_merge($rows, $this->parseRowWithNested($child));
                        }
                    }
                } elseif ($tagName === 'tr') {
                    $rows = array_merge($rows, $this->parseRowWithNested($node));
                }
            }
        }

        return ['rows' => $rows];
    }

    /**
     * Parse satu baris, handle nested table di dalam cell
     */
    private function parseRowWithNested(\DOMElement $tr): array
    {
        $rows = [];
        $normalCells = [];
        $currentCol = 0;

        foreach ($tr->childNodes as $node) {
            if ($node instanceof \DOMElement && in_array(strtolower($node->tagName), ['td', 'th'])) {
                $colspan = (int) ($node->getAttribute('colspan') ?: 1);

                // Cek apakah cell ini punya nested table
                $nestedTables = $this->findAllNestedTables($node);

                if (! empty($nestedTables)) {
                    // Parse semua nested table dengan column offset
                    $nestedStartCol = $currentCol;
                    foreach ($nestedTables as $nestedTable) {
                        $nestedRows = $this->parseNestedTable($nestedTable, $nestedStartCol, $colspan);
                        $rows = array_merge($rows, $nestedRows);
                    }

                    // Cek apakah ada konten teks sebelum/between/after tabel
                    $textContent = $this->getTextOutsideTables($node);
                    if (! empty(trim($textContent))) {
                        // Tambah sebagai baris teks dengan colspan penuh
                        $rows[] = [
                            'cells' => [[
                                'value' => $textContent,
                                'colspan' => $colspan,
                                'rowspan' => 1,
                                'align' => '',
                                'style' => '',
                                'tag' => 'td',
                            ]],
                            'style' => '',
                        ];
                    }
                } else {
                    $normalCells[] = [
                        'value' => $this->getInnerHTML($node),
                        'raw_html' => $node->ownerDocument->saveHTML($node),
                        'colspan' => $colspan,
                        'rowspan' => (int) ($node->getAttribute('rowspan') ?: 1),
                        'height' => (int) ($node->getAttribute('height') ?: 0),
                        'align' => $node->getAttribute('align') ?: '',
                        'style' => $node->getAttribute('style') ?: '',
                        'tag' => strtolower($node->tagName),
                    ];
                }

                $currentCol += $colspan;
            }
        }

        // Jika ada cell normal, tambahkan sebagai baris
        if (! empty($normalCells)) {
            $rows[] = [
                'cells' => $normalCells,
                'style' => $tr->getAttribute('style') ?: '',
            ];
        }

        return $rows;
    }

    /**
     * Cari semua nested table di dalam cell
     */
    private function findAllNestedTables(\DOMElement $node): array
    {
        $tables = [];
        $this->findTablesRecursive($node, $tables);

        return $tables;
    }

    /**
     * Rekursif cari tabel
     */
    private function findTablesRecursive(\DOMElement $node, array &$tables): void
    {
        foreach ($node->childNodes as $child) {
            if ($child instanceof \DOMElement) {
                if (strtolower($child->tagName) === 'table') {
                    $tables[] = $child;
                } else {
                    $this->findTablesRecursive($child, $tables);
                }
            }
        }
    }

    /**
     * Ambil teks yang ada di luar tabel
     */
    private function getTextOutsideTables(\DOMElement $node): string
    {
        $text = '';
        foreach ($node->childNodes as $child) {
            if ($child instanceof \DOMElement) {
                if (strtolower($child->tagName) === 'table') {
                    continue; // Skip tabel
                }
                if (strtolower($child->tagName) === 'div') {
                    // Ambil teks dari div
                    $divText = trim($this->getInnerHTML($child));
                    if (! empty($divText)) {
                        $text .= $divText."\n";
                    }
                }
            } elseif ($child instanceof \DOMText) {
                $text .= $child->textContent;
            }
        }

        return trim($text);
    }

    /**
     * Parse nested table dengan column offset
     */
    private function parseNestedTable(\DOMElement $tableEl, int $colOffset, int $parentColspan): array
    {
        $rows = [];
        $nestedRows = [];

        // Hitung jumlah kolom di nested table
        $nestedMaxCols = 0;
        foreach ($tableEl->childNodes as $node) {
            if ($node instanceof \DOMElement) {
                $tagName = strtolower($node->tagName);
                if ($tagName === 'thead' || $tagName === 'tbody' || $tagName === 'tfoot') {
                    foreach ($node->childNodes as $child) {
                        if ($child instanceof \DOMElement && strtolower($child->tagName) === 'tr') {
                            $colCount = 0;
                            foreach ($child->childNodes as $c) {
                                if ($c instanceof \DOMElement && in_array(strtolower($c->tagName), ['td', 'th'])) {
                                    $colCount += (int) ($c->getAttribute('colspan') ?: 1);
                                }
                            }
                            $nestedMaxCols = max($nestedMaxCols, $colCount);
                        }
                    }
                } elseif ($tagName === 'tr') {
                    $colCount = 0;
                    foreach ($node->childNodes as $c) {
                        if ($c instanceof \DOMElement && in_array(strtolower($c->tagName), ['td', 'th'])) {
                            $colCount += (int) ($c->getAttribute('colspan') ?: 1);
                        }
                    }
                    $nestedMaxCols = max($nestedMaxCols, $colCount);
                }
            }
        }

        // Hitung colspan untuk cell pertama agar text full 1 baris
        // Contoh: parent=8 kolom, offset=0, nested punya 4 cell
        // → cell pertama colspan = parentColspan - offset - nestedMaxCols = 8 - 0 - 4 = 4
        // → cell 2,3,4 masing-masing colspan=1 → total = 4+1+1+1 = 7 kolom (kolom 8 kosong)
        $firstCellColspan = max(1, $parentColspan - $colOffset - $nestedMaxCols);

        foreach ($tableEl->childNodes as $node) {
            if ($node instanceof \DOMElement) {
                $tagName = strtolower($node->tagName);

                if ($tagName === 'thead' || $tagName === 'tbody' || $tagName === 'tfoot') {
                    foreach ($node->childNodes as $child) {
                        if ($child instanceof \DOMElement && strtolower($child->tagName) === 'tr') {
                            $rows[] = $this->parseNestedRow($child, $colOffset, $firstCellColspan);
                        }
                    }
                } elseif ($tagName === 'tr') {
                    $rows[] = $this->parseNestedRow($node, $colOffset, $firstCellColspan);
                }
            }
        }

        return $rows;
    }

    /**
     * Parse baris nested table dengan column offset
     */
    private function parseNestedRow(\DOMElement $tr, int $colOffset, int $firstCellColspan): array
    {
        $cells = [];

        // Tambah empty cells untuk offset
        for ($i = 0; $i < $colOffset; $i++) {
            $cells[] = [
                'value' => '',
                'raw_html' => '',
                'colspan' => 1,
                'rowspan' => 1,
                'align' => '',
                'style' => '',
                'tag' => 'td',
            ];
        }

        $isFirstCell = true;

        foreach ($tr->childNodes as $node) {
            if ($node instanceof \DOMElement && in_array(strtolower($node->tagName), ['td', 'th'])) {
                $cellColspan = (int) ($node->getAttribute('colspan') ?: 1);

                // Cell pertama: gunakan calculated colspan agar sesuai parent
                if ($isFirstCell && $cellColspan === 1) {
                    $cellColspan = $firstCellColspan;
                    $isFirstCell = false;
                }

                $cells[] = [
                    'value' => $this->getInnerHTML($node),
                    'raw_html' => $node->ownerDocument->saveHTML($node),
                    'colspan' => $cellColspan,
                    'rowspan' => (int) ($node->getAttribute('rowspan') ?: 1),
                    'align' => $node->getAttribute('align') ?: '',
                    'style' => $node->getAttribute('style') ?: '',
                    'tag' => strtolower($node->tagName),
                ];
            }
        }

        return [
            'cells' => $cells,
            'style' => $tr->getAttribute('style') ?: '',
        ];
    }

    /**
     * Ambil innerHTML dari element
     */
    private function getInnerHTML(\DOMElement $node): string
    {
        $text = '';
        foreach ($node->childNodes as $child) {
            if ($child instanceof \DOMElement) {
                $tag = strtolower($child->tagName);
                if (in_array($tag, ['div', 'p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6'])) {
                    // Ambil teks dari div/p/heading, tambah newline
                    $childText = trim($this->getInnerHTML($child));
                    if (! empty($childText)) {
                        if (! empty($text)) {
                            $text .= "\n";
                        }
                        $text .= $childText;
                    }
                } elseif ($tag === 'br') {
                    $text .= "\n";
                } elseif ($tag === 'table') {
                    continue; // Skip tabel nested
                } else {
                    // Tag lain (b, strong, span, dll) - ambil teks
                    $childText = trim($this->getInnerHTML($child));
                    if (! empty($childText)) {
                        $text .= $childText;
                    }
                }
            } elseif ($child instanceof \DOMText) {
                $textContent = trim($child->textContent);
                if (! empty($textContent)) {
                    $text .= $textContent;
                }
            }
        }

        return trim($text);
    }

    /**
     * Tulis tabel ke worksheet
     */
    private function writeTable(array $table): void
    {
        // Hitung jumlah kolom maksimal
        $maxCols = 0;
        foreach ($table['rows'] as $row) {
            $colCount = 0;
            foreach ($row['cells'] as $cell) {
                $colCount += $cell['colspan'];
            }
            $maxCols = max($maxCols, $colCount);
        }

        // Kolom identitas (NIK/Loan ID/CIF) dipaksa jadi teks
        $textColumns = $this->detectTextColumns($table);

        // Track merged cells
        $mergedCells = [];

        foreach ($table['rows'] as $rowIndex => $row) {
            $colIndex = 1;

            // Parse row style
            $rowBg = $this->extractBackground($row['style']);

            foreach ($row['cells'] as $cell) {
                // Skip jika cell sudah di-merge
                $cellKey = $this->currentRow.'_'.$colIndex;

                // Cari cell berikutnya yang belum di-merge
                while (isset($mergedCells[$this->currentRow][$colIndex])) {
                    $colIndex++;
                }

                if ($colIndex > $maxCols) {
                    break;
                }

                $value = $cell['value'];

                // Deteksi tipe data
                $dataType = $this->detectDataType($value, $cell);

                // Tulis ke cell
                if (in_array($colIndex, $textColumns, true)) {
                    // Paksa teks: NIK 16 digit tidak boleh jadi float
                    $this->bindText($colIndex, $this->currentRow, $value);
                } elseif ($dataType === DataType::TYPE_NUMERIC) {
                    $isNegative = false;
                    $cleanValue = $value;
                    if (preg_match('/^\((.+)\)$/', $value, $m)) {
                        $isNegative = true;
                        $cleanValue = $m[1];
                    }
                    $numericValue = (float) str_replace(',', '', $cleanValue);
                    if ($isNegative) {
                        $numericValue = -$numericValue;
                    }
                    $this->sheet->setCellValueByColumnAndRow($colIndex, $this->currentRow, $numericValue);
                    $this->sheet->getCellByColumnAndRow($colIndex, $this->currentRow)->getStyle()->getNumberFormat()->setFormatCode('#,##0.00');
                } elseif ($dataType === DataType::TYPE_STRING) {
                    $this->sheet->setCellValueExplicitByColumnAndRow($colIndex, $this->currentRow, $value, DataType::TYPE_STRING);
                } else {
                    $this->sheet->setCellValueByColumnAndRow($colIndex, $this->currentRow, $value);
                }

                // Merge cells
                if ($cell['colspan'] > 1 || $cell['rowspan'] > 1) {
                    $startCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colIndex);
                    $endColIndex = $colIndex + $cell['colspan'] - 1;
                    $endCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($endColIndex);
                    $endRow = $this->currentRow + $cell['rowspan'] - 1;

                    $mergeRange = $startCol.$this->currentRow.':'.$endCol.$endRow;
                    $this->sheet->mergeCells($mergeRange);

                    // Tandai cell yang di-merge
                    for ($r = $this->currentRow; $r <= $endRow; $r++) {
                        for ($c = $colIndex; $c <= $endColIndex; $c++) {
                            if ($r === $this->currentRow && $c === $colIndex) {
                                continue;
                            }
                            $mergedCells[$r][$c] = true;
                        }
                    }
                }

                // Styling
                $this->applyCellStyle($colIndex, $this->currentRow, $cell, $rowBg);

                $colIndex += $cell['colspan'];
            }

            // Set row height dari style tr atau height attribute td
            if (preg_match('/height:\s*(\d+)/', $row['style'], $heightMatch)) {
                $this->sheet->getRowDimension($this->currentRow)->setRowHeight((int) $heightMatch[1]);
            } else {
                // Cek height attribute dari td
                foreach ($row['cells'] as $c) {
                    if (isset($c['height']) && $c['height'] > 0) {
                        $this->sheet->getRowDimension($this->currentRow)->setRowHeight($c['height']);
                        break;
                    }
                }

                // Jika cell punya newline, set row height otomatis
                foreach ($row['cells'] as $c) {
                    if (! empty($c['value']) && substr_count($c['value'], "\n") > 0) {
                        $lineCount = substr_count($c['value'], "\n") + 1;
                        $currentHeight = $this->sheet->getRowDimension($this->currentRow)->getRowHeight();
                        $minHeight = $lineCount * 15; // 15px per baris
                        if ($currentHeight < $minHeight) {
                            $this->sheet->getRowDimension($this->currentRow)->setRowHeight($minHeight);
                        }
                        break;
                    }
                }
            }

            $this->currentRow++;
        }

        // Auto-size columns dengan min/max width
        for ($i = 1; $i <= $maxCols; $i++) {
            $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i);
            $this->sheet->getColumnDimension($colLetter)->setAutoSize(true);
        }

        // Set width yang lebih tepat sesudah auto-size
        $this->sheet->calculateColumnWidths();

        // Kunci lebar kolom identitas.
        //
        // Auto-size + calculateColumnWidths() memakai seluruh isi sheet,
        // termasuk baris judul tabel di atas header ("NAMA LKM",
        // "PT. LKM AKAS", judul laporan). Akibatnya kolom No ikut melebar
        // mengikuti judul itu, dan kolom NIK melebar mengikuti "SANDI LKM".
        // Lebar dihitung ulang hanya dari baris header tabel + isi data.
        $lebarKunci = $this->lebarKolomData($maxCols);

        for ($i = 1; $i <= $maxCols; $i++) {
            $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i);
            $dimension = $this->sheet->getColumnDimension($colLetter);

            if (isset($lebarKunci[$i])) {
                $dimension->setWidth($lebarKunci[$i]);
                $dimension->setAutoSize(false);
            }
        }

        // Apply min/max width dan sesuaikan berdasarkan header.
        //
        // PENTING: auto-size di Excel menghitung lebar TEKS, sehingga kolom
        // yang isinya angka (kolom sandi c/e/f/g/n) ikut melebar mengikuti header
        // yang panjang — nama/deskripsi seperti "Dalam Perhatian Khusus".
        // Kolom itu isinya 1-2 digit, jadi lebarnya dikunci manual di sini.
        $lebarSandi = $this->deteksiKolomSandi($maxCols);

        for ($i = 1; $i <= $maxCols; $i++) {
            $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i);
            $dimension = $this->sheet->getColumnDimension($colLetter);
            $currentWidth = $dimension->getWidth();

            if (isset($lebarSandi[$i])) {
                $dimension->setWidth($lebarSandi[$i]);
                $dimension->setAutoSize(false);

                continue;
            }

            // Deteksi header kolom untuk set width yang tepat.
            // Baris header bisa lebih dari satu (mis. judul di baris 1-2 lalu
            // sub-header di baris 7), jadi tabel dengan baris judul/identitas
            // di atas ikut dipindai — jangan hanya 5 baris pertama.
            $headerText = '';
            $batasHeader = min(12, $this->currentRow);
            for ($row = 1; $row <= $batasHeader; $row++) {
                $cellValue = $this->sheet->getCell($colLetter.$row)->getValue();
                if ($cellValue && ! empty(trim($cellValue))) {
                    $headerText = strtolower(trim($cellValue));
                    break;
                }
            }

            // Set width berdasarkan tipe kolom
            if ($i === 1 && in_array($headerText, ['no', 'no.', 'no '])) {
                // Kolom No
                $dimension->setWidth(5);
                $dimension->setAutoSize(false);
            } elseif (in_array($headerText, ['tanggal', 'tgl', 'date'])) {
                // Kolom tanggal
                $dimension->setWidth(14);
                $dimension->setAutoSize(false);
            } elseif (in_array($headerText, ['mulai', 'jatuh tempo', 'jatuh tempo akhir', 'tgl cair', 'tgl_lunas'])) {
                // Sub-header kolom tanggal pada tabel yang judulnya di
                // colspan (mis. "Jangka Waktu" > Mulai / Jatuh Tempo).
                // Isinya YYYY-MM-DD = 10 karakter, jadi lebar minimum 8
                // akan membuat sel terpotong vertikal.
                $dimension->setWidth(14);
                $dimension->setAutoSize(false);
            } elseif (in_array($headerText, ['ref id.', 'ref id', 'ref', 'kode', 'kode akun', 'kd. rek', 'kd.rek'])) {
                // Kolom kode/referensi
                $dimension->setWidth(14);
                $dimension->setAutoSize(false);
            } elseif (in_array($headerText, ['debit', 'kredit', 'saldo', 'jumlah'])) {
                // Kolom nominal
                $dimension->setWidth(18);
                $dimension->setAutoSize(false);
            } elseif (in_array($headerText, ['ins'])) {
                // Kolom ins (pendek)
                $dimension->setWidth(5);
                $dimension->setAutoSize(false);
            } elseif ($currentWidth > 50) {
                // Batasi max width untuk kolom lain (keterangan dll)
                $dimension->setWidth(50);
                $dimension->setAutoSize(false);
            } elseif ($currentWidth < 8) {
                // Minimum width
                $dimension->setWidth(8);
                $dimension->setAutoSize(false);
            }
        }
    }

    /**
     * Hitung lebar kolom dari baris header tabel dan baris data saja.
     *
     * Mengabaikan baris judul/identitas di atas tabel laporan, yang kalau
     * ikut dihitung membuat kolom No dan kolom NIK melebar berlebihan.
     *
     * Header tabel dideteksi dari baris yang isinya 'no' (kolom a).
     *
     * @return array<int, float>
     */
    private function lebarKolomData(int $maxCols): array
    {
        $barisHeader = null;

        for ($row = 1; $row <= min(12, $this->currentRow); $row++) {
            $v = trim((string) $this->sheet->getCell('A'.$row)->getValue());
            if (strcasecmp($v, 'no') === 0 || strcasecmp($v, 'no.') === 0) {
                $barisHeader = $row;
                break;
            }
        }

        if ($barisHeader === null) {
            return [];
        }

        $lebar = [];

        for ($i = 1; $i <= $maxCols; $i++) {
            $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i);

            $panjang = 0;

            // Header baris ini dan baris berikutnya (untuk sub-header seperti
            // "Mulai" / "Jatuh Tempo" pada kolom dengan judul di colspan).
            for ($row = $barisHeader; $row <= $barisHeader + 1; $row++) {
                $panjang = max($panjang, mb_strlen(trim((string) $this->sheet->getCell($colLetter.$row)->getValue())));
            }

            // Isi data. Cukup beberapa baris pertama — laporan bisa ratusan
            // baris dan setiap sel menambah biaya proses.
            $dipakai = 0;
            for ($row = $barisHeader + 2; $row <= $this->currentRow; $row++) {
                if ($dipakai >= 40) {
                    break;
                }

                $v = trim((string) $this->sheet->getCell($colLetter.$row)->getValue());
                if ($v === '') {
                    continue;
                }

                $panjang = max($panjang, mb_strlen($v));
                $dipakai++;
            }

            $lebar[$i] = $panjang + 1.5;
        }

        return $lebar;
    }

    /**
     * Lebar tetap untuk kolom yang isinya sandi angka pendek.
     *
     * Tanpa ini, auto-size_triggered oleh header panjang membuat kolom kode
     * (Jenis Nasabah, Jenis Penggunaan, Sektor Usaha, Periode Pembayaran,
     * Jenis Agunan) jadi tidak perlu lebar.
     *
     * @return array<int, float>
     */
    private function deteksiKolomSandi(int $maxCols): array
    {
        $sandikan = [
            'jenis nasabah', 'jenis penggunaan', 'sektor usaha',
            'periode pembayaran', 'jenis agunan', 'kualitas',
        ];

        $lebar = [];

        for ($i = 1; $i <= $maxCols; $i++) {
            $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i);

            $header = null;
            for ($row = 1; $row <= min(12, $this->currentRow); $row++) {
                $v = trim((string) $this->sheet->getCell($colLetter.$row)->getValue());
                if ($v !== '') {
                    $header = mb_strtolower($v);
                    break;
                }
            }

            if ($header === null) {
                continue;
            }

            foreach ($sandikan as $label) {
                if (str_contains($header, $label)) {
                    // "Kualitas" bisa berisi teks panjang ("Dalam Perhatian
                    // Khusus"), jadi lebarkan sedikit.
                    // Lebar dibuat cukup untuk muat header satu baris
                    // ("Periode Pembayaran", "Saldo Pinjaman (Baki Debet)"),
                    // supaya Excel tidak memecahnya jadi dua baris.
                    $lebar[$i] = $label === 'kualitas' ? 22.0 : 20.0;
                    break;
                }
            }
        }

        return $lebar;
    }

    /**
     * Cari indeks kolom yang header-nya kolom identitas (NIK/KTP/Loan ID/CIF).
     *
     * Header dibaca dari baris <th>. Karena tabel memakai colspan, posisi kolom
     * dihitung dengan jalan berjalan (akumulasi colspan) sama seperti writeTable().
     * <th> dengan colspan diperluas ke seluruh rentang kolomnya.
     */
    private function detectTextColumns(array $table): array
    {
        $textColumns = [];

        foreach ($table['rows'] as $row) {
            $hasHeaderCell = false;
            foreach ($row['cells'] as $cell) {
                if ($cell['tag'] === 'th') {
                    $hasHeaderCell = true;
                    break;
                }
            }
            if (! $hasHeaderCell) {
                continue;
            }

            $colIndex = 1;
            foreach ($row['cells'] as $cell) {
                $colspan = max(1, (int) $cell['colspan']);

                if ($cell['tag'] === 'th') {
                    $label = $this->normalizeHeader($cell['value']);
                    if ($label !== '' && $this->isIdentityHeader($label)) {
                        for ($i = 0; $i < $colspan; $i++) {
                            $textColumns[] = $colIndex + $i;
                        }
                    }
                }

                $colIndex += $colspan;
            }
        }

        return array_values(array_unique($textColumns));
    }

    /**
     * Normalisasi teks header: lowercase, buang titik/garis, collapse whitespace.
     */
    private function normalizeHeader(string $value): string
    {
        $label = mb_strtolower(trim($value));
        $label = str_replace(['.', '_'], ' ', $label);
        $label = preg_replace('/\s+/', ' ', $label) ?? $label;

        return trim($label);
    }

    /**
     * Apakah header ini kolom identitas yang wajib dipaksa jadi teks?
     */
    private function isIdentityHeader(string $label): bool
    {
        if (in_array($label, self::TEXT_COLUMNS, true)) {
            return true;
        }

        // Cocokkan juga kolom yang menempel pada label lain,
        // mis. "NIK" pada "NIK" / "NIK PENJAMIN" / "NO. KTP PEMINJAM"
        foreach (self::TEXT_COLUMNS as $needle) {
            if (str_contains($label, $needle)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Tulis nilai sebagai teks murni.
     *
     * - NULL/kosong -> string kosong "" (tipe tetap string, bukan numeric).
     * - Angka panjang (>= 16 digit, mis. NIK) tidak pernah lewat konversi float.
     * - Number format dipaksa "@" (Text) supaya Excel tidak memformat ulang.
     */
    private function bindText(int $col, int $row, string $value): void
    {
        $value = trim($value);

        $this->sheet->setCellValueExplicitByColumnAndRow($col, $row, $value, DataType::TYPE_STRING);
        $this->sheet->getCellByColumnAndRow($col, $row)->getStyle()->getNumberFormat()
            ->setFormatCode('@');
    }

    /**
     * Deteksi tipe data cell
     */
    private function detectDataType(string $value, array $cell): string
    {
        $value = trim($value);

        if (empty($value)) {
            return DataType::TYPE_STRING;
        }

        // Cek apakah header (th tag)
        if ($cell['tag'] === 'th') {
            return DataType::TYPE_STRING;
        }

        // Cek apakah angka (format: 1,234,567.00 atau (1,234,567.00) atau 0)
        if (preg_match('/^\(?\d[\d,]*\.?\d*\)?$/', $value)) {
            // Cek digit signifikan — float presisi max ~15 digit
            $clean = str_replace([',', '(', ')'], '', $value);
            $clean = ltrim($clean, '0') ?: '0';
            $digits = str_replace('.', '', $clean);
            if (strlen($digits) > 15) {
                return DataType::TYPE_STRING;
            }

            return DataType::TYPE_NUMERIC;
        }

        return DataType::TYPE_STRING;
    }

    /**
     * Extract background color dari style
     */
    private function extractBackground(string $style): string
    {
        if (preg_match('/background(?:-color)?:\s*([^;]+)/', $style, $match)) {
            return trim($match[1]);
        }

        return '';
    }

    /**
     * Apply style ke cell
     */
    private function applyCellStyle(int $col, int $row, array $cell, string $rowBg): void
    {
        $cellObj = $this->sheet->getCellByColumnAndRow($col, $row);
        $style = $cellObj->getStyle();

        // Alignment
        $alignment = $style->getAlignment();

        switch ($cell['align']) {
            case 'center':
                $alignment->setHorizontal(Alignment::HORIZONTAL_CENTER);
                break;
            case 'right':
                $alignment->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                break;
            default:
                $alignment->setHorizontal(Alignment::HORIZONTAL_LEFT);
        }

        $alignment->setVertical(Alignment::VERTICAL_BOTTOM);

        // Wrap text hanya untuk sel yang benar-benar berbaris banyak.
        // Kalau selalu menyala, Excel menampilkan header yang melebihi lebar
        // kolom sebagai dua baris bertanda hubung ("Jenis Penggu- naan").
        // Isi sel sendiri tetap utuh; yang teruswrap hanya tampilannya.
        $styleLower = strtolower($cell['style']);
        $nowrap = str_contains($styleLower, 'white-space:nowrap') || str_contains($styleLower, 'white-space: nowrap');
        $multiline = str_contains((string) ($cell['value'] ?? ''), "\n");

        $alignment->setWrapText(! $nowrap && $multiline);

        // Font - deteksi dari style attribute atau raw_html
        $font = new Font();
        $font->setName('Arial');

        // Deteksi font-size dari style atau raw_html
        $fontSize = 11; // default
        $styleToCheck = $cell['style'];
        if (isset($cell['raw_html'])) {
            $styleToCheck .= ' '.$cell['raw_html'];
        }

        // Cari font-size terbesar (untuk judul ambil yang terbesar)
        if (preg_match_all('/font-size:\s*(\d+)\s*px/i', $styleToCheck, $sizeMatches)) {
            $fontSize = max(array_map('intval', $sizeMatches[1]));
        }
        $font->setSize($fontSize);

        // Deteksi bold dari tag th, style font-weight, atau konten <b>
        $isBold = false;
        if ($cell['tag'] === 'th') {
            $isBold = true;
        }
        if (strpos($cell['style'], 'font-weight') !== false) {
            $isBold = true;
        }
        // Cek raw_html untuk <b> atau <strong>
        if (isset($cell['raw_html']) && (stripos($cell['raw_html'], '<b') !== false || stripos($cell['raw_html'], '<strong') !== false)) {
            $isBold = true;
        }

        $font->setBold($isBold);
        $style->setFont($font);

        // Background
        if (! empty($rowBg)) {
            $fill = $style->getFill();
            $fill->setFillType(Fill::FILL_SOLID);

            // Parse background color
            if (preg_match('/rgb\((\d+),\s*(\d+),\s*(\d+)\)/', $rowBg, $colorMatch)) {
                $r = dechex((int) $colorMatch[1]);
                $g = dechex((int) $colorMatch[2]);
                $b = dechex((int) $colorMatch[3]);
                $fill->getStartColor()->setARGB('FF'.strtoupper(str_pad($r, 2, '0', STR_PAD_LEFT).str_pad($g, 2, '0', STR_PAD_LEFT).str_pad($b, 2, '0', STR_PAD_LEFT)));
            } elseif (preg_match('/#([0-9A-Fa-f]{6})/', $rowBg, $colorMatch)) {
                $fill->getStartColor()->setARGB('FF'.strtoupper($colorMatch[1]));
            }
        }

        // Border - abu-abu tipis seperti default Excel
        $borders = $style->getBorders();
        $borders->getTop()->setBorderStyle(Border::BORDER_THIN)->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('FFB4B4B4'));
        $borders->getBottom()->setBorderStyle(Border::BORDER_THIN)->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('FFB4B4B4'));
        $borders->getLeft()->setBorderStyle(Border::BORDER_THIN)->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('FFB4B4B4'));
        $borders->getRight()->setBorderStyle(Border::BORDER_THIN)->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('FFB4B4B4'));
    }

    /**
     * Set show gridlines
     */
    public function setShowGridlines(bool $show): self
    {
        $this->sheet->setShowGridlines($show);

        return $this;
    }

    /**
     * Simpan ke file
     */
    public function save(string $path): void
    {
        $writer = new Xlsx($this->spreadsheet);
        $writer->save($path);
    }

    /**
     * Output ke php://output
     */
    public function output(): void
    {
        $writer = new Xlsx($this->spreadsheet);
        $writer->save('php://output');
    }

    /**
     * Get spreadsheet instance
     */
    public function getSpreadsheet(): Spreadsheet
    {
        return $this->spreadsheet;
    }
}
