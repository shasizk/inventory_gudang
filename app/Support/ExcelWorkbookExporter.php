<?php

namespace App\Support;

use RuntimeException;
use ZipArchive;

class ExcelWorkbookExporter
{
    public function download(string $filename, array $sheet)
    {
        abort_unless(class_exists(ZipArchive::class), 503, 'Ekstensi PHP ZipArchive diperlukan untuk membuat file Excel.');

        if (empty($sheet['blocks'])) {
            throw new RuntimeException('Tidak ada data tabel untuk diekspor ke Excel.');
        }

        $tempPath = tempnam(sys_get_temp_dir(), 'inventory-xlsx-');
        if ($tempPath === false) {
            throw new RuntimeException('Tidak dapat menyiapkan file sementara untuk ekspor Excel.');
        }

        $zip = null;
        $zipOpened = false;
        try {
            $zip = new ZipArchive;
            if ($zip->open($tempPath, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Tidak dapat membuat arsip Excel.');
            }
            $zipOpened = true;

            $parts = [
                '[Content_Types].xml' => $this->contentTypesXml(),
                '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8"?>'
                    .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                    .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
                    .'</Relationships>',
                'xl/workbook.xml' => $this->workbookXml($sheet['name'] ?? 'Laporan'),
                'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8"?>'
                    .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                    .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
                    .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
                    .'</Relationships>',
                'xl/styles.xml' => $this->stylesXml(),
                'xl/worksheets/sheet1.xml' => $this->worksheetXml($sheet),
            ];

            foreach ($parts as $path => $contents) {
                if (! $zip->addFromString($path, $contents)) {
                    throw new RuntimeException('Gagal menulis bagian file Excel: '.$path);
                }
            }

            $closed = $zip->close();
            $zipOpened = false;
            if (! $closed) {
                throw new RuntimeException('Tidak dapat menyelesaikan file Excel.');
            }

            $contents = file_get_contents($tempPath);
            if ($contents === false) {
                throw new RuntimeException('Gagal membaca file Excel yang telah dibuat.');
            }
        } finally {
            if ($zipOpened && $zip instanceof ZipArchive) {
                $zip->close();
            }
            if (is_file($tempPath)) {
                unlink($tempPath);
            }
        }

        return response($contents, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function worksheetXml(array $sheet): string
    {
        $blocks = array_values($sheet['blocks'] ?? []);
        $columnCount = max(1, max(array_map(
            fn (array $block) => count($block['headers'] ?? []),
            $blocks
        )));
        $lastColumn = $this->columnName($columnCount);
        $widths = array_values($sheet['widths'] ?? []);
        $columnsXml = '';

        for ($column = 1; $column <= $columnCount; $column++) {
            $width = $widths[$column - 1] ?? 22;
            $columnsXml .= '<col min="'.$column.'" max="'.$column.'" width="'.$width.'" customWidth="1"/>';
        }

        $rowsXml = '';
        $mergeReferences = [];
        $rowNumber = 1;
        $rowsXml .= $this->styledRow($rowNumber, [$sheet['title'] ?? 'Laporan'], 1, 30);
        $mergeReferences[] = 'A'.$rowNumber.':'.$lastColumn.$rowNumber;

        $rowNumber = 2;
        $rowsXml .= $this->styledRow($rowNumber, [$sheet['subtitle'] ?? ''], 2, 22);
        $mergeReferences[] = 'A'.$rowNumber.':'.$lastColumn.$rowNumber;
        $rowsXml .= '<row r="3" ht="8" customHeight="1"/>';
        $rowNumber = 4;
        $firstHeaderRow = null;
        $lastHeaderRow = null;

        foreach ($blocks as $blockIndex => $block) {
            if ($blockIndex > 0) {
                $rowsXml .= '<row r="'.$rowNumber.'" ht="10" customHeight="1"/>';
                $rowNumber++;
            }

            if (filled($block['title'] ?? null)) {
                $rowsXml .= $this->styledRow($rowNumber, [$block['title']], 3, 24);
                $mergeReferences[] = 'A'.$rowNumber.':'.$lastColumn.$rowNumber;
                $rowNumber++;
            }

            $firstHeaderRow ??= $rowNumber;
            $lastHeaderRow = $rowNumber;
            $rowsXml .= $this->styledRow($rowNumber, array_values($block['headers'] ?? []), 4, 32);
            $rowNumber++;

            foreach (array_values($block['rows'] ?? []) as $dataRow) {
                $style = $rowNumber % 2 === 0 ? 7 : 5;
                $rowsXml .= $this->styledRow($rowNumber, array_values($dataRow), $style, 26, true);
                $rowNumber++;
            }
        }

        $lastRow = max(3, $rowNumber - 1);
        $autoFilter = ! empty($sheet['auto_filter'])
            && count($blocks) === 1
            && $firstHeaderRow !== null
            ? '<autoFilter ref="A'.$firstHeaderRow.':'.$lastColumn.max($lastHeaderRow, $lastRow).'"/>'
            : '';
        $mergeCells = $mergeReferences === []
            ? ''
            : '<mergeCells count="'.count($mergeReferences).'"><'.implode('/><', array_map(
                fn (string $reference) => 'mergeCell ref="'.$reference.'"',
                $mergeReferences
            )).'/></mergeCells>';

        return '<?xml version="1.0" encoding="UTF-8"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
            .'<dimension ref="A1:'.$lastColumn.$lastRow.'"/>'
            .'<sheetViews><sheetView showGridLines="0" workbookViewId="0">'
            .'<pane ySplit="2" topLeftCell="A3" activePane="bottomLeft" state="frozen"/>'
            .'<selection pane="bottomLeft" activeCell="A3" sqref="A3"/>'
            .'</sheetView></sheetViews>'
            .'<sheetFormatPr defaultRowHeight="19"/>'
            .'<cols>'.$columnsXml.'</cols>'
            .'<sheetData>'.$rowsXml.'</sheetData>'
            .$autoFilter
            .$mergeCells
            .'<pageMargins left="0.3" right="0.3" top="0.5" bottom="0.5" header="0.2" footer="0.2"/>'
            .'<pageSetup orientation="landscape" fitToWidth="1" fitToHeight="0" paperSize="9"/>'
            .'</worksheet>';
    }

    private function styledRow(int $rowNumber, array $values, int $style, int $height, bool $body = false): string
    {
        $cells = '';

        foreach ($values as $columnIndex => $value) {
            $reference = $this->columnName($columnIndex + 1).$rowNumber;
            $cellStyle = $style;

            if ($body && (is_int($value) || is_float($value))) {
                $cellStyle = $style === 7 ? 8 : 6;
                $cells .= '<c r="'.$reference.'" s="'.$cellStyle.'" t="n"><v>'.$value.'</v></c>';

                continue;
            }

            $escaped = htmlspecialchars((string) ($value ?? ''), ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $cells .= '<c r="'.$reference.'" s="'.$cellStyle.'" t="inlineStr"><is><t xml:space="preserve">'
                .$escaped.'</t></is></c>';
        }

        if (in_array($style, [1, 2, 3], true)) {
            $cells = '<c r="A'.$rowNumber.'" s="'.$style.'" t="inlineStr"><is><t xml:space="preserve">'
                .htmlspecialchars((string) ($values[0] ?? ''), ENT_XML1 | ENT_QUOTES, 'UTF-8')
                .'</t></is></c>';
        }

        return '<row r="'.$rowNumber.'" ht="'.$height.'" customHeight="1">'.$cells.'</row>';
    }

    private function contentTypesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>';
    }

    private function workbookXml(string $name): string
    {
        $safeName = htmlspecialchars($name, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        return '<?xml version="1.0" encoding="UTF-8"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            .'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<bookViews><workbookView/></bookViews>'
            .'<sheets><sheet name="'.$safeName.'" sheetId="1" r:id="rId1"/></sheets>'
            .'</workbook>';
    }

    private function stylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<numFmts count="0"/>'
            .'<fonts count="5">'
            .'<font><sz val="10"/><color rgb="FF263238"/><name val="Aptos"/></font>'
            .'<font><b/><sz val="16"/><color rgb="FFFFFFFF"/><name val="Aptos Display"/></font>'
            .'<font><b/><sz val="11"/><color rgb="FF164E49"/><name val="Aptos"/></font>'
            .'<font><sz val="10"/><color rgb="FF52615E"/><name val="Aptos"/></font>'
            .'<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Aptos"/></font>'
            .'</fonts>'
            .'<fills count="5">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FF164E49"/><bgColor indexed="64"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFEAF2F0"/><bgColor indexed="64"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFF5F8F7"/><bgColor indexed="64"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="2">'
            .'<border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border><left/><right/><top/><bottom style="thin"><color rgb="FFD7E1DF"/></bottom><diagonal/></border>'
            .'</borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="9">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            .'<xf numFmtId="0" fontId="3" fillId="3" borderId="0" xfId="0" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            .'<xf numFmtId="0" fontId="2" fillId="3" borderId="0" xfId="0" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            .'<xf numFmtId="0" fontId="4" fillId="2" borderId="1" xfId="0" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            .'<xf numFmtId="0" fontId="0" fillId="4" borderId="1" xfId="0" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>'
            .'<xf numFmtId="0" fontId="0" fillId="4" borderId="1" xfId="0" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            .'</cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            .'</styleSheet>';
    }

    private function columnName(int $number): string
    {
        $name = '';
        while ($number > 0) {
            $remainder = ($number - 1) % 26;
            $name = chr(65 + $remainder).$name;
            $number = intdiv($number - 1, 26);
        }

        return $name;
    }
}
