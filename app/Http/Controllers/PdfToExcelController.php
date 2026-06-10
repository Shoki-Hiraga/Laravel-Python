<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class PdfToExcelController extends Controller
{
    private string $pythonBin  = '/home/chasercb750/anaconda3/envs/rembg-env/bin/python3';
    private string $scriptPath = 'app/python-dev/aseesment_scan.py';

    // ----------------------------------------------------------------
    // アップロード画面の表示
    // ----------------------------------------------------------------
    public function index()
    {
        return view('main.pdf_to_excel');
    }

    // ----------------------------------------------------------------
    // PDFアップロード
    // ----------------------------------------------------------------
    public function upload(Request $request)
    {
        $request->validate([
            'pdfs'   => 'required|array|min:1',
            'pdfs.*' => 'required|file|mimes:pdf|max:20480',
        ]);

        $batchId    = Str::uuid()->toString();
        $dirPath    = "pdf_uploads/{$batchId}";
        $dirAbsPath = storage_path('app/' . $dirPath);

        $storedFiles = [];
        foreach ($request->file('pdfs') as $pdf) {
            $originalName  = $pdf->getClientOriginalName();
            $stored        = $pdf->storeAs($dirPath, $originalName);
            $storedFiles[] = [
                'path'     => $stored,
                'original' => $originalName,
            ];
        }

        // フォルダ作成後に権限を付与（Webサーバーが読めるように）
        if (is_dir($dirAbsPath)) {
            chmod($dirAbsPath, 0755);
        }

        session([
            "pdf_batch_{$batchId}" => [
                'files'     => $storedFiles,
                'dir_path'  => $dirPath,
                'xlsx_path' => null,
                'status'    => 'uploaded',
            ],
        ]);

        return redirect('/pdf-to-excel')->with([
            'batch_id' => $batchId,
            'status'   => count($storedFiles) . '件のPDFをアップロードしました。',
        ]);
    }

    // ----------------------------------------------------------------
    // Python実行：PDF → Excel 変換
    // ----------------------------------------------------------------
    public function process(Request $request)
    {
        $batchId = $request->input('batch_id');
        $batch   = session("pdf_batch_{$batchId}");

        if (!$batch) {
            return redirect('/pdf-to-excel')->with('status', 'セッションが見つかりません。もう一度アップロードしてください。');
        }

        $scriptAbsPath = base_path($this->scriptPath);
        $xlsxName      = 'output_' . date('Ymd_His') . '.xlsx';
        $xlsxRelPath   = $batch['dir_path'] . '/' . $xlsxName;
        $xlsxAbsPath   = storage_path('app/' . $xlsxRelPath);

        $pdfArgs = [];
        foreach ($batch['files'] as $f) {
            $pdfArgs[] = '"' . storage_path('app/' . $f['path']) . '"';
        }

        $cmd = "{$this->pythonBin} \"{$scriptAbsPath}\" " . implode(' ', $pdfArgs) . " --output \"{$xlsxAbsPath}\"";

        $output    = [];
        $returnVar = 0;
        exec($cmd . ' 2>&1', $output, $returnVar);

        $log   = [];
        $log[] = "Pythonスクリプト: {$scriptAbsPath}";
        $log[] = "コマンド: {$cmd}";
        $log[] = "リターンコード: {$returnVar}";
        $log[] = "------ 実行ログ ------";
        $log   = array_merge($log, $output);
        $log[] = "----------------------";

        if ($returnVar !== 0 || !file_exists($xlsxAbsPath)) {
            $log[] = "❌ 処理に失敗しました。";

            return view('main.pdf_to_excel', [
                'batch_id' => $batchId,
                'log'      => $log,
                'status'   => '変換処理に失敗しました。ログを確認してください。',
            ]);
        }

        $log[] = "✅ 処理成功 → {$xlsxAbsPath}";

        $batch['xlsx_path'] = $xlsxRelPath;
        $batch['status']    = 'done';
        session(["pdf_batch_{$batchId}" => $batch]);

        return view('main.pdf_to_excel', [
            'batch_id'   => $batchId,
            'log'        => $log,
            'xlsx_ready' => true,
            'status'     => count($batch['files']) . '件の変換が完了しました。',
        ]);
    }

    // ----------------------------------------------------------------
    // Excelダウンロード & ファイル全削除
    // ----------------------------------------------------------------
    public function download(Request $request)
    {
        $batchId = $request->query('batch_id');

        if (!$batchId) {
            return redirect('/pdf-to-excel')->with('status', 'batch_idが指定されていません。もう一度アップロードしてください。');
        }

        // セッションに頼らず、フォルダを直接探してxlsxファイルを見つける
        $dirAbsPath = storage_path('app/pdf_uploads/' . $batchId);

        if (!is_dir($dirAbsPath)) {
            Log::warning('⚠️ バッチフォルダが存在しません', ['path' => $dirAbsPath]);
            return redirect('/pdf-to-excel')->with('status', 'Excelファイルが見つかりませんでした。もう一度「変換実行」してください。');
        }

        // フォルダ内のxlsxファイルを検索
        $xlsxFiles = glob($dirAbsPath . '/*.xlsx');

        if (empty($xlsxFiles)) {
            Log::warning('⚠️ xlsxファイルが存在しません', ['dir' => $dirAbsPath]);
            return redirect('/pdf-to-excel')->with('status', 'Excelファイルが見つかりませんでした。もう一度「変換実行」してください。');
        }

        // 最新のxlsxを使用（複数あれば最新）
        $xlsxAbsPath  = end($xlsxFiles);
        $downloadName = 'USS出品依頼票_' . date('Ymd_His') . '.xlsx';

        // ダウンロード後にフォルダごと削除
        $dirRelPath = 'pdf_uploads/' . $batchId;
        Storage::deleteDirectory($dirRelPath);
        session()->forget("pdf_batch_{$batchId}");

        return response()->download($xlsxAbsPath, $downloadName)->deleteFileAfterSend(true);
    }
}