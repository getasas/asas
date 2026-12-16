<?php

declare(strict_types=1);

namespace Modules\Exports\Support;

use DateTimeInterface;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\WriterInterface;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options as XlsxOptions;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;

/**
 * Writes rows to an XLSX or CSV file one at a time. The only place a cell is made.
 *
 * A text value is always a text cell: left to guess, a value starting with "=" becomes a formula that runs in the
 * admin's Excel. A CSV has no cell types, so such a value gets a leading apostrophe instead.
 */
final class SheetWriter
{
    private WriterInterface $writer;

    private bool $csv;

    private bool $open = false;

    /** @var array<int, Style> */
    private array $styles = [];

    /** @param  list<Column>  $columns */
    public function __construct(
        string $path,
        string $format,
        private readonly array $columns,
        bool $rightToLeft,
        string $tempFolder,
    ) {
        $this->csv = $format === 'csv';

        if ($this->csv) {
            // The writer starts the file with a UTF-8 BOM, without which Excel reads Arabic as garbage.
            $this->writer = new CsvWriter;
        } else {
            $options = new XlsxOptions;
            $options->setTempFolder($tempFolder);
            $options->DEFAULT_COLUMN_WIDTH = 20;
            $this->writer                  = new XlsxWriter($options);
        }

        $this->writer->openToFile($path);
        $this->open = true;

        if ($this->writer instanceof XlsxWriter && $rightToLeft) {
            $this->writer->getCurrentSheet()->setSheetView((new SheetView)->setRightToLeft(true));
        }

        $this->writer->addRow(new Row(
            array_map(fn (Column $c) => $this->textCell($c->heading), $this->columns),
            (new Style)->setFontBold(),
        ));
    }

    public function add(mixed $row): void
    {
        $cells = [];

        foreach ($this->columns as $i => $column) {
            $cells[] = $this->cell($i, $column, $column->value($row));
        }

        $this->writer->addRow(new Row($cells));
    }

    public function close(): void
    {
        if ($this->open) {
            $this->open = false;
            $this->writer->close();
        }
    }

    private function cell(int $index, Column $column, string|int|float|DateTimeInterface|null $value): Cell
    {
        if ($value === null) {
            return Cell::fromValue(null);
        }

        if ($value instanceof DateTimeInterface) {
            return $this->csv
                ? $this->textCell($value->format('Y-m-d H:i'))
                : new Cell\DateTimeCell($value, $this->styles[$index] ??= (new Style)->setFormat('yyyy-mm-dd hh:mm'));
        }

        if (is_string($value)) {
            return $this->textCell($value);
        }

        if ($column->type !== Column::MONEY) {
            return new Cell\NumericCell($value, null);
        }

        if ($this->csv) {
            // A number, never a formula: "-12.50" must stay a number too.
            return new Cell\StringCell(number_format((float) $value, $column->decimals, '.', ''), null);
        }

        $format = $column->decimals > 0 ? '#,##0.'.str_repeat('0', $column->decimals) : '#,##0';

        return new Cell\NumericCell($value, $this->styles[$index] ??= (new Style)->setFormat($format));
    }

    private function textCell(string $value): Cell
    {
        // A plain phone number or whole number is left as it is; anything else that could start a formula is not.
        if ($this->csv && preg_match('/^[=+\-@\t\r\n]/', $value) === 1 && preg_match('/^\+?\d+$/', $value) !== 1) {
            $value = "'".$value;
        }

        return new Cell\StringCell($value, null);
    }
}
