<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use App\Models\PdfBatch;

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

        $batchId    = Str::uuid()->toString();
        $dirPath    = "pdf_uploads/{$batchId}";
        $dirAbsPath = storage_path('app/' . $dirPath);

        $storedFiles = [];
        foreach ($request->file('pdfs') as $pdf) {
            $originalName  = $pdf->getClientOriginalName();
            $stored        = $pdf->storeAs($dirPath, $originalName);
            $storedFiles[] = $stored;
        }

        // フォルダ権限を付与（Webサーバーが読めるように）
        if (is_dir($dirAbsPath)) {
            chmod($dirAbsPath, 0755);
        }

        // DBにレコード作成
        $batch = PdfBatch::create([
            'dir_path' => $dirPath,
            'status'   => 'uploaded',
        ]);

        return redirect('/pdf-to-excel/' . $batch->id)->with([
            'status' => count($storedFiles) . '件のPDFをアップロードしました。',
        ]);
    }

    // ----------------------------------------------------------------
    // アップロード完了画面（変換実行ボタンを表示）
    // ----------------------------------------------------------------
    public function show($id)
    {
        $batch = PdfBatch::findOrFail($id);
        return view('main.pdf_to_excel', compact('batch'));
    }

    // ----------------------------------------------------------------
    // Python実行：PDF → Excel 変換
    // ----------------------------------------------------------------
    public function process(Request $request, $id)
    {
        $batch = PdfBatch::findOrFail($id);

        $scriptAbsPath = base_path($this->scriptPath);
        $dirAbsPath    = storage_path('app/' . $batch->dir_path);
        $xlsxName      = 'output_' . date('Ymd_His') . '.xlsx';
        $xlsxRelPath   = $batch->dir_path . '/' . $xlsxName;
        $xlsxAbsPath   = storage_path('app/' . $xlsxRelPath);

        // フォルダ内のPDFを全て取得
        $pdfFiles = glob($dirAbsPath . '/*.pdf');
        if (empty($pdfFiles)) {
            return view('main.pdf_to_excel', [
                'batch'  => $batch,
                'log'    => ['❌ PDFファイルが見つかりませんでした。'],
                'status' => 'PDFファイルが見つかりませんでした。',
            ]);
        }

        $pdfArgs = array_map(fn($p) => '"' . $p . '"', $pdfFiles);
        $cmd     = "{$this->pythonBin} \"{$scriptAbsPath}\" " . implode(' ', $pdfArgs) . " --output \"{$xlsxAbsPath}\"";

        $output    = [];
        $returnVar = 0;
        exec($cmd . ' 2>&1', $output, $returnVar);

        // ImageController と同じスタイルのログ配列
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
                'batch'  => $batch,
                'log'    => $log,
                'status' => '変換処理に失敗しました。ログを確認してください。',
            ]);
        }

        $log[] = "✅ 処理成功 → {$xlsxAbsPath}";

        // DBを更新
        $batch->update([
            'xlsx_path' => $xlsxRelPath,
            'status'    => 'done',
        ]);

        return view('main.pdf_to_excel', [
            'batch'      => $batch,
            'log'        => $log,
            'xlsx_ready' => true,
            'status'     => count($pdfFiles) . '件の変換が完了しました。',
        ]);
    }

    // ----------------------------------------------------------------
    // Excelダウンロード & ファイル全削除
    // ----------------------------------------------------------------
    public function download($id)
    {
        $batch = PdfBatch::findOrFail($id);

        if ($batch->status !== 'done' || !$batch->xlsx_path) {
            Log::warning('⚠️ 変換が完了していません', ['id' => $id]);
            return redirect('/pdf-to-excel')->with('status', 'Excelファイルが見つかりませんでした。もう一度「変換実行」してください。');
        }

        $xlsxAbsPath  = storage_path('app/' . $batch->xlsx_path);
        $dirPath      = $batch->dir_path;
        $downloadName = 'USS出品依頼票_' . date('Ymd_His') . '.xlsx';

        if (!file_exists($xlsxAbsPath)) {
            Log::warning('⚠️ Excelファイルが存在しません', ['path' => $xlsxAbsPath]);
            return redirect('/pdf-to-excel')->with('status', 'Excelファイルが見つかりませんでした。もう一度「変換実行」してください。');
        }

        // DBから削除
        $batch->delete();

        // レスポンス送信後にフォルダごと削除
        register_shutdown_function(function () use ($dirPath) {
            Storage::deleteDirectory($dirPath);
        });

        return response()->download($xlsxAbsPath, $downloadName)->deleteFileAfterSend(true);
    }
}
