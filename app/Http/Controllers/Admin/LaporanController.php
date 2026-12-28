<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Cuti;
use App\Models\Pengguna;
use App\Models\Presensi;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LaporanController extends Controller
{
    public function index(Request $request)
    {
        $filters = $this->validatedAttendanceFilters($request);
        $query = $this->attendanceQuery($filters);
        $ringkasan = [
            'total' => (clone $query)->count(),
            'hadir' => (clone $query)->whereNotNull('waktu_masuk')->count(),
            'terlambat' => (clone $query)->where('menit_terlambat', '>', 0)->count(),
        ];
        $presensi = $query->orderByDesc('tanggal')->orderBy('pengguna_id')->paginate(15)->withQueryString();
        $karyawan = Pengguna::where('role', 'karyawan')->orderBy('nama')->get(['id', 'nama']);

        return view('admin.laporan.index', compact('presensi', 'karyawan', 'filters', 'ringkasan'));
    }

    public function export(Request $request): StreamedResponse
    {
        $filters = $this->validatedAttendanceFilters($request);
        $query = $this->attendanceQuery($filters)->orderBy('tanggal')->orderBy('pengguna_id');
        $filename = 'laporan-presensi-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($query) {
            $output = fopen('php://output', 'w');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, [
                'Tanggal', 'Nama Karyawan', 'Email', 'Shift', 'Jam Masuk', 'Jam Pulang',
                'Status Kehadiran', 'Menit Terlambat', 'Diverifikasi Oleh',
                'Waktu Verifikasi', 'Catatan Verifikasi',
            ], ';');

            $query->chunk(500, function ($records) use ($output) {
                foreach ($records as $record) {
                    fputcsv($output, [
                        $record->tanggal?->format('d-m-Y') ?? '',
                        $this->safeSpreadsheetValue($record->pengguna?->nama ?? ''),
                        $this->safeSpreadsheetValue($record->pengguna?->email ?? ''),
                        $record->label_shift,
                        $record->waktu_masuk?->format('H:i:s') ?? '',
                        $record->waktu_pulang?->format('H:i:s') ?? '',
                        $record->status_kehadiran,
                        $record->menit_terlambat,
                        $this->safeSpreadsheetValue($record->verifikator?->nama ?? ''),
                        $record->diverifikasi_pada?->format('d-m-Y H:i:s') ?? '',
                        $this->safeSpreadsheetValue($record->catatan_verifikasi ?? ''),
                    ], ';');
                }
            });
            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function cuti(Request $request)
    {
        $filters = $this->validatedLeaveFilters($request);
        $query = $this->leaveQuery($filters);
        $ringkasan = [
            'total' => (clone $query)->count(),
            'menunggu' => (clone $query)->where('status', 'Menunggu')->count(),
            'disetujui' => (clone $query)->where('status', 'Disetujui')->count(),
            'ditolak' => (clone $query)->where('status', 'Ditolak')->count(),
        ];
        $cuti = $query->orderByDesc('tanggal_diajukan')->paginate(15)->withQueryString();
        $karyawan = Pengguna::where('role', 'karyawan')->orderBy('nama')->get(['id', 'nama']);

        return view('admin.laporan.cuti', compact('cuti', 'karyawan', 'filters', 'ringkasan'));
    }

    public function exportCuti(Request $request): StreamedResponse
    {
        $filters = $this->validatedLeaveFilters($request);
        $query = $this->leaveQuery($filters)->orderBy('tanggal_diajukan')->orderBy('pengguna_id');
        $filename = 'laporan-cuti-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($query) {
            $output = fopen('php://output', 'w');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, [
                'Tanggal Pengajuan', 'Nama Karyawan', 'Email', 'Tanggal Mulai',
                'Tanggal Selesai', 'Alasan', 'Status', 'Catatan Admin',
            ], ';');

            $query->chunk(500, function ($records) use ($output) {
                foreach ($records as $record) {
                    fputcsv($output, [
                        $record->tanggal_diajukan?->format('d-m-Y H:i') ?? '',
                        $this->safeSpreadsheetValue($record->pengguna?->nama ?? ''),
                        $this->safeSpreadsheetValue($record->pengguna?->email ?? ''),
                        $record->tanggal_mulai?->format('d-m-Y') ?? '',
                        $record->tanggal_selesai?->format('d-m-Y') ?? '',
                        $this->safeSpreadsheetValue($record->alasan ?? ''),
                        $record->status,
                        $this->safeSpreadsheetValue($record->catatan_admin ?? ''),
                    ], ';');
                }
            });
            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function exportXlsx(Request $request)
    {
        $filters = $this->validatedAttendanceFilters($request);
        $query = $this->attendanceQuery($filters)->orderBy('tanggal')->orderBy('pengguna_id');
        $filename = 'laporan-presensi-'.now()->format('Ymd-His').'.xlsx';

        $headers = [
            'Tanggal', 'Nama Karyawan', 'Email', 'Shift', 'Jam Masuk', 'Jam Pulang',
            'Status Kehadiran', 'Menit Terlambat', 'Diverifikasi Oleh',
            'Waktu Verifikasi', 'Catatan Verifikasi',
        ];

        $rows = [];
        $query->chunk(500, function ($records) use (&$rows) {
            foreach ($records as $record) {
                $rows[] = [
                    $record->tanggal?->format('d-m-Y') ?? '',
                    $record->pengguna?->nama ?? '',
                    $record->pengguna?->email ?? '',
                    $record->label_shift,
                    $record->waktu_masuk?->format('H:i:s') ?? '',
                    $record->waktu_pulang?->format('H:i:s') ?? '',
                    $record->status_kehadiran,
                    $record->menit_terlambat,
                    $record->verifikator?->nama ?? '',
                    $record->diverifikasi_pada?->format('d-m-Y H:i:s') ?? '',
                    $record->catatan_verifikasi ?? '',
                ];
            }
        });

        return $this->generateXlsxResponse($headers, $rows, $filename);
    }

    public function exportCutiXlsx(Request $request)
    {
        $filters = $this->validatedLeaveFilters($request);
        $query = $this->leaveQuery($filters)->orderBy('tanggal_diajukan')->orderBy('pengguna_id');
        $filename = 'laporan-cuti-'.now()->format('Ymd-His').'.xlsx';

        $headers = [
            'Tanggal Pengajuan', 'Nama Karyawan', 'Email', 'Tanggal Mulai',
            'Tanggal Selesai', 'Alasan', 'Status', 'Catatan Admin',
        ];

        $rows = [];
        $query->chunk(500, function ($records) use (&$rows) {
            foreach ($records as $record) {
                $rows[] = [
                    $record->tanggal_diajukan?->format('d-m-Y H:i') ?? '',
                    $record->pengguna?->nama ?? '',
                    $record->pengguna?->email ?? '',
                    $record->tanggal_mulai?->format('d-m-Y') ?? '',
                    $record->tanggal_selesai?->format('d-m-Y') ?? '',
                    $record->alasan ?? '',
                    $record->status,
                    $record->catatan_admin ?? '',
                ];
            }
        });

        return $this->generateXlsxResponse($headers, $rows, $filename);
    }

    private function validatedAttendanceFilters(Request $request): array
    {
        return $request->validate([
            'tanggal_mulai' => ['nullable', 'date'],
            'tanggal_selesai' => ['nullable', 'date', 'after_or_equal:tanggal_mulai'],
            'pengguna_id' => ['nullable', 'integer', 'exists:pengguna,id'],
            'shift' => ['nullable', 'in:semua,pagi,malam'],
        ]);
    }

    private function validatedLeaveFilters(Request $request): array
    {
        return $request->validate([
            'tanggal_mulai' => ['nullable', 'date'],
            'tanggal_selesai' => ['nullable', 'date', 'after_or_equal:tanggal_mulai'],
            'pengguna_id' => ['nullable', 'integer', 'exists:pengguna,id'],
            'status' => ['nullable', 'in:Menunggu,Disetujui,Ditolak'],
        ]);
    }

    private function attendanceQuery(array $filters)
    {
        return Presensi::query()->with(['pengguna', 'verifikator'])
            ->when($filters['tanggal_mulai'] ?? null, fn ($query, $date) => $query->whereDate('tanggal', '>=', $date))
            ->when($filters['tanggal_selesai'] ?? null, fn ($query, $date) => $query->whereDate('tanggal', '<=', $date))
            ->when($filters['pengguna_id'] ?? null, fn ($query, $id) => $query->where('pengguna_id', $id))
            ->when(in_array($filters['shift'] ?? null, ['pagi', 'malam'], true), fn ($query) => $query->where('jenis_shift', $filters['shift']));
    }

    private function leaveQuery(array $filters)
    {
        return Cuti::query()->with('pengguna')
            ->when($filters['tanggal_mulai'] ?? null, fn ($query, $date) => $query->whereDate('tanggal_diajukan', '>=', $date))
            ->when($filters['tanggal_selesai'] ?? null, fn ($query, $date) => $query->whereDate('tanggal_diajukan', '<=', $date))
            ->when($filters['pengguna_id'] ?? null, fn ($query, $id) => $query->where('pengguna_id', $id))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status));
    }

    private function safeSpreadsheetValue(string $value): string
    {
        return preg_match('/^(?:[\x00-\x20\p{Z}]*[=+\-@]|[\t\r\n])/u', $value) ? "'".$value : $value;
    }

    private function generateXlsxResponse(array $headers, array $rows, string $filename)
    {
        $tempFile = tempnam(sys_get_temp_dir(), 'xlsx_');
        $zip = new \ZipArchive();
        
        if ($zip->open($tempFile, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            abort(500, 'Failed to create XLSX file');
        }

        $sheetData = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'.
            '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'.
            '<sheetData>';

        $rowIndex = 1;
        $sheetData .= '<row r="'.$rowIndex.'">';
        foreach ($headers as $colIndex => $header) {
            $cellRef = $this->columnLetter($colIndex + 1).$rowIndex;
            $sheetData .= '<c r="'.$cellRef.'" t="inlineStr"><is><t>'.htmlspecialchars($header, ENT_XML1, 'UTF-8').'</t></is></c>';
        }
        $sheetData .= '</row>';

        foreach ($rows as $row) {
            $rowIndex++;
            $sheetData .= '<row r="'.$rowIndex.'">';
            foreach ($row as $colIndex => $value) {
                $cellRef = $this->columnLetter($colIndex + 1).$rowIndex;
                $sheetData .= '<c r="'.$cellRef.'" t="inlineStr"><is><t>'.htmlspecialchars((string) $value, ENT_XML1, 'UTF-8').'</t></is></c>';
            }
            $sheetData .= '</row>';
        }

        $sheetData .= '</sheetData></worksheet>';

        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetData);
        $zip->addFromString('[Content_Types].xml',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'.
            '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'.
            '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'.
            '<Default Extension="xml" ContentType="application/xml"/>'.
            '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'.
            '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'.
            '</Types>'
        );
        $zip->addFromString('_rels/.rels',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'.
            '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.
            '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'.
            '</Relationships>'
        );
        $zip->addFromString('xl/_rels/workbook.xml.rels',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'.
            '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.
            '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'.
            '</Relationships>'
        );
        $zip->addFromString('xl/workbook.xml',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'.
            '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'.
            '<sheets><sheet name="Sheet1" sheetId="1" r:id="rId1"/></sheets>'.
            '</workbook>'
        );

        $zip->close();

        return response()->download($tempFile, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    private function columnLetter(int $col): string
    {
        $letter = '';
        while ($col > 0) {
            $col--;
            $letter = chr(65 + ($col % 26)).$letter;
            $col = (int) ($col / 26);
        }

        return $letter;
    }
}
