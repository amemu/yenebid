<?php

namespace App\Services;

use DateTimeInterface;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;
use ZipArchive;

class XlsxExportService
{
    private const MAX_ROWS_PER_SHEET = 1_048_576;
    private const MAX_COLUMNS = 16_384;

    /**
     * Build a standards-compliant XLSX workbook without buffering all rows in memory.
     *
     * @param  list<string>  $headers
     * @param  iterable<list<mixed>>  $rows
     * @return string Temporary workbook path; the caller must delete it after download.
     */
    public function create(string $sheetName, array $headers, iterable $rows): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('Excel export requires the PHP ZIP extension.');
        }
        if ($headers === [] || count($headers) > self::MAX_COLUMNS) {
            throw new RuntimeException('The export has no columns or exceeds Excel’s column limit.');
        }

        $archivePath = tempnam(sys_get_temp_dir(), 'santim-export-');
        if ($archivePath === false) {
            throw new RuntimeException('Could not create a temporary export file.');
        }

        $sheetPaths = [];
        $zip = null;

        try {
            $sheetIndex = 1;
            [$handle, $sheetPaths[$sheetIndex]] = $this->startSheet($sheetName, $sheetIndex, $headers);
            $rowNumber = 1;
            $numericColumns = $this->numericColumns($headers);

            foreach ($rows as $row) {
                if ($rowNumber >= self::MAX_ROWS_PER_SHEET) {
                    $this->finishSheet($handle, $headers, $rowNumber);
                    fclose($handle);

                    $sheetIndex++;
                    [$handle, $sheetPaths[$sheetIndex]] = $this->startSheet($sheetName, $sheetIndex, $headers);
                    $rowNumber = 1;
                }

                $rowNumber++;
                fwrite($handle, $this->rowXml($row, $rowNumber, $headers, $numericColumns));
            }

            $this->finishSheet($handle, $headers, $rowNumber);
            fclose($handle);

            $zip = new ZipArchive;
            if ($zip->open($archivePath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Could not build the Excel workbook.');
            }

            $zip->addFromString('[Content_Types].xml', $this->contentTypes(count($sheetPaths)));
            $zip->addFromString('_rels/.rels', $this->rootRelationships());
            $zip->addFromString('xl/workbook.xml', $this->workbookXml($sheetName, count($sheetPaths)));
            $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRelationships(count($sheetPaths)));
            $zip->addFromString('xl/styles.xml', $this->stylesXml());

            foreach ($sheetPaths as $index => $path) {
                if (! $zip->addFile($path, 'xl/worksheets/sheet'.$index.'.xml')) {
                    throw new RuntimeException('Could not add worksheet data to the Excel workbook.');
                }
            }

            if (! $zip->close()) {
                throw new RuntimeException('Could not finish the Excel workbook.');
            }
            $zip = null;

            return $archivePath;
        } catch (Throwable $exception) {
            if ($zip instanceof ZipArchive) {
                $zip->close();
            }
            @unlink($archivePath);

            throw $exception;
        } finally {
            foreach ($sheetPaths as $path) {
                @unlink($path);
            }
        }
    }

    /**
     * @param  list<string>  $headers
     * @return array{resource, string}
     */
    private function startSheet(string $name, int $index, array $headers): array
    {
        $path = tempnam(sys_get_temp_dir(), 'santim-sheet-');
        if ($path === false) {
            throw new RuntimeException('Could not create a temporary worksheet.');
        }
        $handle = fopen($path, 'wb');
        if ($handle === false) {
            @unlink($path);
            throw new RuntimeException('Could not write the worksheet.');
        }

        fwrite($handle, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>');
        fwrite($handle, '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">');
        fwrite($handle, '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>');
        fwrite($handle, '<sheetFormatPr defaultRowHeight="15"/><sheetData>');
        fwrite($handle, $this->rowXml($headers, 1, $headers, []));

        return [$handle, $path];
    }

    /**
     * @param  resource  $handle
     * @param  list<string>  $headers
     */
    private function finishSheet($handle, array $headers, int $lastRow): void
    {
        fwrite($handle, '</sheetData><autoFilter ref="A1:'.$this->columnName(count($headers)).$lastRow.'"/></worksheet>');
    }

    /**
     * @param  array<mixed>  $row
     * @param  list<string>  $headers
     * @param  list<int>  $numericColumns
     */
    private function rowXml(array $row, int $rowNumber, array $headers, array $numericColumns): string
    {
        $xml = '<row r="'.$rowNumber.'">';
        foreach ($headers as $index => $header) {
            $reference = $this->columnName($index + 1).$rowNumber;
            $value = mb_substr($this->stringValue($row[$index] ?? null), 0, 32000, 'UTF-8');
            $style = $rowNumber === 1 ? ' s="1"' : '';

            if ($rowNumber !== 1 && in_array($index, $numericColumns, true) && preg_match('/^-?(?:\d+\.?\d*|\.\d+)$/D', $value)) {
                $xml .= '<c r="'.$reference.'"'.$style.'><v>'.$value.'</v></c>';
                continue;
            }

            $xml .= '<c r="'.$reference.'" t="inlineStr"'.$style.'><is><t xml:space="preserve">'.$this->xmlText($value).'</t></is></c>';
        }
        $xml .= '</row>';

        return $xml;
    }

    /**
     * @param  list<string>  $headers
     * @return list<int>
     */
    private function numericColumns(array $headers): array
    {
        $exact = [
            'id', 'amount', 'fee', 'charged_amount', 'winning_amount', 'available_balance',
            'reserved_balance', 'bonus_balance', 'estimated_value', 'min_bid', 'max_bid',
            'participation_fee', 'bid_fee', 'frequency', 'eligible_bid_count',
            'participant_count', 'bid_count', 'amount_minor', 'deposit_minimum',
            'deposit_percentage', 'deposit_cap', 'expiry_days', 'loyalty_required_bids',
        ];

        $columns = [];
        foreach ($headers as $index => $header) {
            $name = Str::snake($header);
            if (in_array($name, $exact, true)
                || preg_match('/(?:^|_)(?:id|count|amount|balance|fee|value|frequency|minor)(?:_|$)/', $name)) {
                $columns[] = $index;
            }
        }

        return $columns;
    }

    private function stringValue(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }
        if (is_array($value)) {
            return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';
        }
        if (is_object($value) && ! $value instanceof \Stringable) {
            return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';
        }

        return (string) $value;
    }

    private function xmlText(string $value): string
    {
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $value) ?? '';

        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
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

    private function contentTypes(int $sheetCount): string
    {
        $overrides = '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
        for ($index = 1; $index <= $sheetCount; $index++) {
            $overrides .= '<Override PartName="/xl/worksheets/sheet'.$index.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'.$overrides.'</Types>';
    }

    private function rootRelationships(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>';
    }

    private function workbookXml(string $baseName, int $sheetCount): string
    {
        $sheets = '';
        for ($index = 1; $index <= $sheetCount; $index++) {
            $name = $index === 1 ? $baseName : $baseName.' '.($index);
            $name = Str::of($name)->replaceMatches('/[\\\\\/\?\*\:\[\]]/', ' ')->trim(" '")->limit(31, '');
            $sheets .= '<sheet name="'.$this->xmlText((string) $name).'" sheetId="'.$index.'" r:id="rId'.$index.'"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>'.$sheets.'</sheets></workbook>';
    }

    private function workbookRelationships(int $sheetCount): string
    {
        $relationships = '';
        for ($index = 1; $index <= $sheetCount; $index++) {
            $relationships .= '<Relationship Id="rId'.$index.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$index.'.xml"/>';
        }
        $relationships .= '<Relationship Id="rId'.($sheetCount + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$relationships.'</Relationships>';
    }

    private function stylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="2"><font><sz val="11"/><color theme="1"/><name val="Calibri"/><family val="2"/></font><font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Calibri"/><family val="2"/></font></fonts>'
            .'<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF3E2D69"/><bgColor indexed="64"/></patternFill></fill></fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/></cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            .'</styleSheet>';
    }
}
