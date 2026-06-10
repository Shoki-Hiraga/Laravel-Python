<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <title>USS出品依頼票 PDF→Excel変換</title>
    <link rel="stylesheet" href="{{ asset('css/image_python.css') }}">
    @include('components.header')
</head>
<body>

    {{-- ローディングオーバーレイ（実行ボタン押下時に表示） --}}
    <div id="loading-overlay" style="display: none;">
        <div class="spinner"></div>
        <p>PDF変換を実行中です。<br>しばらくお待ちください...</p>
    </div>

    {{-- 変換完了モーダル --}}
    @if (isset($log))
    <div id="result-modal" class="modal-overlay">
        <div class="modal-content">
            <h2>変換処理が完了しました</h2>
            <div class="modal-buttons">
                <button id="download-modal-btn">Excelをダウンロードする</button>
                <button id="view-log-btn">開発ログを見る</button>
            </div>
        </div>
    </div>
    @endif

    <div class="container">
        <h1>USS出品依頼票 PDF → Excel 一括変換</h1>

        {{-- ステータスメッセージ --}}
        @if (session('status'))
            <div class="alert">{{ session('status') }}</div>
        @endif
        @if (isset($status) && !isset($log))
            <div class="alert">{{ $status }}</div>
        @endif

        {{-- アップロード・実行セクション（ログ表示中は非表示） --}}
        @if (!isset($log))
        <div class="functional-section">
            <h2>① PDFファイルをアップロード</h2>

            <form action="/pdf-to-excel/upload" method="POST" enctype="multipart/form-data" class="form-section">
                @csrf
                <input type="file" id="fileInput" name="pdfs[]" multiple accept=".pdf" required>
                <div id="fileList"></div>
                <button type="submit">アップロード</button>
            </form>

            <h2>② 変換実行</h2>

            @if (session('batch_id') || isset($batch_id))
                @php $currentBatchId = session('batch_id') ?? $batch_id; @endphp
                <form action="/pdf-to-excel/process" method="POST" class="form-section" id="process-form">
                    @csrf
                    <input type="hidden" name="batch_id" value="{{ $currentBatchId }}">
                    <button type="submit">変換実行</button>
                </form>
            @else
                <form class="form-section">
                    <button type="button" disabled>変換実行（先にアップロードしてください）</button>
                </form>
            @endif
        </div>
        @endif

        {{-- 実行ログ --}}
        @if (isset($log))
            <div class="log-section">
                <h2>実行ログ</h2>
                <h3><a href="/pdf-to-excel">TOPページへ</a></h3>
                <pre class="terminal-log">
                    @foreach ($log as $line)
                        <span>{{ $line }}</span>
                    @endforeach
                </pre>
            </div>
        @endif

        {{-- ダウンロードボタン（変換成功時のみ） --}}
        @if (isset($xlsx_ready) && $xlsx_ready)
            <div class="download-section">
                <h2>③ Excelをダウンロード</h2>
                <ul class="image-list">
                    <li>
                        USS出品依頼票.xlsx
                        <a href="/pdf-to-excel/download?batch_id={{ $batch_id }}">ダウンロード</a>
                    </li>
                </ul>
                <p style="font-size: 0.85rem; color: #888; margin-top: 8px;">
                    ※ダウンロード後、サーバー上のPDF・Excelファイルは自動的に削除されます
                </p>
            </div>
        @endif

        {{-- 操作ガイド（ログ表示中は非表示） --}}
        @if (!isset($log))
        <div class="info-section">
            <h2>操作ガイド</h2>
            <ul>
                <li>PDFを1枚〜複数選択してアップロードボタンを押す</li>
                <li>アップロード完了後に「変換実行」ボタンを押す</li>
                <li>変換完了後にExcelをダウンロードする
                    <ul>
                        <li>※ダウンロードしたらサーバーのファイルは削除されます</li>
                    </ul>
                </li>
            </ul>
        </div>
        @endif

    </div>

<script>
document.addEventListener("DOMContentLoaded", function () {

    // ---- ファイル選択プレビュー（image.blade.php と同じ実装） ----
    const fileInput = document.getElementById("fileInput");
    const fileList  = document.getElementById("fileList");
    let selectedFiles = [];

    if (fileInput) {
        fileInput.addEventListener("change", function () {
            selectedFiles = Array.from(fileInput.files);
            renderFileList();
        });
    }

    function renderFileList() {
        fileList.innerHTML = "";
        selectedFiles.forEach((file, index) => {
            const item = document.createElement("div");
            item.classList.add("file-item");
            item.innerHTML = `
                ${file.name}
                <button type="button" onclick="removeFile(${index})">削除</button>
            `;
            fileList.appendChild(item);
        });
        const dataTransfer = new DataTransfer();
        selectedFiles.forEach(file => dataTransfer.items.add(file));
        fileInput.files = dataTransfer.files;
    }

    window.removeFile = function (index) {
        selectedFiles.splice(index, 1);
        renderFileList();
    };

    // ---- 実行ボタン：ローディング表示（image.blade.php と同じ実装） ----
    const processForm = document.getElementById('process-form');
    if (processForm) {
        processForm.addEventListener('submit', function () {
            document.getElementById('loading-overlay').style.display = 'flex';
            document.querySelectorAll('button').forEach(btn => btn.disabled = true);
        });
    }

    // ---- 完了モーダルのボタン処理 ----
    @if (isset($log))
        const resultModal    = document.getElementById('result-modal');
        const downloadBtn    = document.getElementById('download-modal-btn');
        const viewLogBtn     = document.getElementById('view-log-btn');

        @if (isset($xlsx_ready) && $xlsx_ready)
            downloadBtn.addEventListener('click', function () {
                window.location.href = '/pdf-to-excel/download?batch_id={{ $batch_id }}';
            });
        @else
            downloadBtn.style.display = 'none';
        @endif

        viewLogBtn.addEventListener('click', function () {
            resultModal.style.display = 'none';
        });
    @endif

});
</script>
</body>
</html>
