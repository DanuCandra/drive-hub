<?php

namespace App;

use RuntimeException;
use XMLWriter;
use ZipArchive;

class AttendanceReportWorkbook
{
    private const string SPREADSHEET = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const string OFFICE_REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private const string PACKAGE_REL = 'http://schemas.openxmlformats.org/package/2006/relationships';

    /** @param list<array{name: string, headers: list<string>, widths: list<int>, duration_column: int, rows: iterable<array{list<string|int|float|null>, bool}>}> $sheets */
    public function write(array $sheets, string $range): string
    {
        $result = $this->temporaryFile();
        $parts = [];
        $finished = false;
        $zip = new ZipArchive;

        try {
            if ($zip->open($result, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('File Excel tidak dapat dibuat.');
            }
            $types = '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>';
            $types .= '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
            $relationships = '<Relationship Id="Styles" Type="'.self::OFFICE_REL.'/styles" Target="styles.xml"/>';
            $sheetElements = '';
            foreach ($sheets as $index => $sheet) {
                $id = $index + 1;
                $path = "worksheets/sheet$id.xml";
                $part = $this->temporaryFile();
                $parts[] = $part;
                $this->writeSheet($part, $sheet, $range);
                $zip->addFile($part, "xl/$path");
                $types .= '<Override PartName="/xl/'.$path.'" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
                $relationships .= '<Relationship Id="Sheet'.$id.'" Type="'.self::OFFICE_REL.'/worksheet" Target="'.$path.'"/>';
                $name = htmlspecialchars($sheet['name'], ENT_QUOTES | ENT_XML1, 'UTF-8');
                $sheetElements .= '<sheet name="'.$name.'" sheetId="'.$id.'" r:id="Sheet'.$id.'"/>';
            }
            $zip->addFromString('[Content_Types].xml', '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'.$types.'</Types>');
            $zip->addFromString('_rels/.rels', '<Relationships xmlns="'.self::PACKAGE_REL.'"><Relationship Id="Workbook" Type="'.self::OFFICE_REL.'/officeDocument" Target="xl/workbook.xml"/></Relationships>');
            $zip->addFromString('xl/_rels/workbook.xml.rels', '<Relationships xmlns="'.self::PACKAGE_REL.'">'.$relationships.'</Relationships>');
            $zip->addFromString('xl/workbook.xml', '<workbook xmlns="'.self::SPREADSHEET.'" xmlns:r="'.self::OFFICE_REL.'"><sheets>'.$sheetElements.'</sheets></workbook>');
            $zip->addFromString('xl/styles.xml', $this->styles());

            if (! $zip->close()) {
                throw new RuntimeException('File Excel tidak dapat disimpan.');
            }
            $finished = true;

            return $result;
        } finally {
            if (! $finished && $zip->filename !== '') {
                $zip->unchangeAll();
                $zip->close();
            }
            foreach ($parts as $part) {
                unlink($part);
            }
            if (! $finished && is_file($result)) {
                unlink($result);
            }
        }
    }

    /** @param array{name: string, headers: list<string>, widths: list<int>, duration_column: int, rows: iterable<array{list<string|int|float|null>, bool}>} $sheet */
    private function writeSheet(string $path, array $sheet, string $range): void
    {
        $xml = new XMLWriter;
        if (! $xml->openUri($path)) {
            throw new RuntimeException('Lembar Excel tidak dapat dibuat.');
        }
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('worksheet');
        $xml->writeAttribute('xmlns', self::SPREADSHEET);
        $xml->writeRaw('<sheetViews><sheetView workbookViewId="0"><pane ySplit="2" topLeftCell="A3" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>');
        $xml->startElement('cols');
        foreach ($sheet['widths'] as $index => $width) {
            $position = $index + 1;
            $xml->writeRaw("<col min=\"$position\" max=\"$position\" width=\"$width\" customWidth=\"1\"/>");
        }
        $xml->endElement();
        $xml->startElement('sheetData');
        $this->row($xml, 1, ['Periode', $range], 0);
        $this->row($xml, 2, $sheet['headers'], 1);
        $rowNumber = 2;
        foreach ($sheet['rows'] as [$values, $flagged]) {
            $this->row($xml, ++$rowNumber, $values, $flagged ? 3 : 0, $sheet['duration_column']);
        }
        $xml->endElement();
        $lastColumn = chr(64 + count($sheet['headers']));
        $xml->writeRaw("<autoFilter ref=\"A2:$lastColumn$rowNumber\"/>");
        $xml->endDocument();
        $xml->flush();
    }

    /** @param list<string|int|float|null> $values */
    private function row(XMLWriter $xml, int $number, array $values, int $style, ?int $durationColumn = null): void
    {
        $xml->startElement('row');
        $xml->writeAttribute('r', (string) $number);
        foreach ($values as $index => $value) {
            $xml->startElement('c');
            $xml->writeAttribute('r', chr(65 + $index).$number);
            $xml->writeAttribute('s', (string) ($index === $durationColumn ? ($style === 3 ? 4 : 2) : $style));
            if (is_string($value)) {
                $xml->writeAttribute('t', 'inlineStr');
                $xml->startElement('is');
                $xml->startElement('t');
                $xml->writeAttribute('xml:space', 'preserve');
                $xml->text(preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $value) ?? '');
                $xml->endElement();
                $xml->endElement();
            } elseif ($value !== null) {
                $xml->writeElement('v', (string) $value);
            }
            $xml->endElement();
        }
        $xml->endElement();
    }

    private function temporaryFile(): string
    {
        $file = tempnam(sys_get_temp_dir(), 'drivehub-');
        if ($file === false) {
            throw new RuntimeException('Penyimpanan sementara laporan tidak tersedia.');
        }

        return $file;
    }

    private function styles(): string
    {
        return <<<'XML'
<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
    <numFmts count="1"><numFmt numFmtId="164" formatCode="[h]:mm"/></numFmts>
    <fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>
    <fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFFCE8E6"/><bgColor indexed="64"/></patternFill></fill></fills>
    <borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>
    <cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>
    <cellXfs count="5">
        <xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>
        <xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>
        <xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>
        <xf numFmtId="0" fontId="0" fillId="2" borderId="0" xfId="0" applyFill="1"/>
        <xf numFmtId="164" fontId="0" fillId="2" borderId="0" xfId="0" applyFill="1" applyNumberFormat="1"/>
    </cellXfs>
    <cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>
</styleSheet>
XML;
    }
}
