<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class PdfToExcelController extends Controller
{
    // ImageController と同じ anaconda3 環境の Python を使用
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

        // バッチIDを生成してセッションに保存
        $batchId  = Str::uuid()->toString();
        $dirPath  = "pdf_uploads/{$batchId}";

        $storedFiles = [];
        foreach ($request->file('pdfs') as $pdf) {
            $originalName = $pdf->getClientOriginalName();
            $stored       = $pdf->storeAs($dirPath, $originalName);
            $storedFiles[] = [
                'path'     => $stored,
                'original' => $originalName,
            ];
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

        // PDFの絶対パスを配列で構築
        $pdfArgs = [];
        foreach ($batch['files'] as $f) {
            $pdfArgs[] = '"' . storage_path('app/' . $f['path']) . '"';
        }

        $cmd = "{$this->pythonBin} \"{$scriptAbsPath}\" " . implode(' ', $pdfArgs) . " --output \"{$xlsxAbsPath}\"";

        $output    = [];
        $returnVar = 0;

        exec($cmd . ' 2>&1', $output, $returnVar);

        // ImageController と同じスタイルのログ配列
        $log = [];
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

        // セッション更新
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
        $batch   = session("pdf_batch_{$batchId}");

        if (!$batch || $batch['status'] !== 'done' || !$batch['xlsx_path']) {
            Log::warning('⚠️ ダウンロードファイルが存在しません', [
                'batch_id' => $batchId,
            ]);
            return redirect('/pdf-to-excel')->with('status', 'Excelファイルが見つかりませんでした。もう一度「変換実行」してください。');
        }

        $xlsxAbsPath  = storage_path('app/' . $batch['xlsx_path']);
        $downloadName = 'USS出品依頼票_' . date('Ymd_His') . '.xlsx';

        if (!file_exists($xlsxAbsPath)) {
            Log::warning('⚠️ Excelファイルが存在しません', ['path' => $xlsxAbsPath]);
            return redirect('/pdf-to-excel')->with('status', 'Excelファイルが見つかりませんでした。もう一度「変換実行」してください。');
        }

        // ダウンロード後にPDF・Excel・ディレクトリをまとめて削除
        Storage::deleteDirectory($batch['dir_path']);

        // セッション削除
        session()->forget("pdf_batch_{$batchId}");

        return response()->download($xlsxAbsPath, $downloadName)->deleteFileAfterSend(true);
    }
}