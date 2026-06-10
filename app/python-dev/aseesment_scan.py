"""
aseesment_scan.py  ―  Laravel連携バッチ処理版
------------------------------------------------
使い方:
    python aseesment_scan.py <pdf1> [pdf2 ...] --output <output.xlsx>

依存:
    pip install pdfplumber openpyxl
"""

import sys
import re
import json
import argparse
from pathlib import Path

import pdfplumber
import openpyxl
from openpyxl.styles import Font, PatternFill, Alignment, Border, Side
from openpyxl.utils import get_column_letter

# ===================================================================
# 1. 座標マッピング定義
# ===================================================================
FIELDS = [
    ("オークション会場",    460, 580,   5,  30),
    ("排気量",             255, 340,  65,  90),
    ("型式",               340, 580,  65,  90),
    ("初度登録年月",        120, 200, 105, 145),
    ("メーカー",            180, 310, 100, 125),
    ("車名",               190, 310, 120, 145),
    ("形状・ドア数",        300, 340, 110, 135),
    ("グレード",            340, 470, 108, 145),
    ("駆動",               455, 510, 108, 125),
    ("車検",                90, 265, 143, 165),
    ("シフト",             310, 360, 150, 165),
    ("純正品SR",           395, 450, 145, 160),
    ("純正品カワ",          390, 435, 161, 177),
    ("純AW",               440, 500, 145, 160),
    ("PS",                 490, 530, 145, 165),
    ("PW",                 535, 580, 145, 165),
    ("TV",                 445, 485, 161, 177),
    ("ナビ",               485, 525, 161, 177),
    ("エアB",              528, 580, 161, 177),
    ("走行距離(km)",        115, 220, 170, 190),
    ("冷房",               320, 365, 175, 192),
    ("外色",                50, 160, 205, 225),
    ("カラーNo",            200, 270, 205, 225),
    ("新車整備手帳",        318, 345, 205, 225),
    ("燃料",                65, 160, 228, 245),
    ("年式",                50, 100, 262, 285),
    ("輸入区分",            100, 210, 262, 290),
    ("ハンドル",            210, 270, 262, 290),
    ("リサイクル預託金",     95, 175, 293, 315),
    ("乗車定員",            195, 230, 293, 315),
    ("登録No",              360, 580, 290, 308),
    ("車台No",              355, 580, 307, 328),
    ("注意事項",             40, 370, 330, 420),
    ("荷台内寸_長さ(cm)",    55, 125, 638, 658),
    ("荷台内寸_幅(cm)",     130, 205, 638, 658),
    ("荷台内寸_高さ(cm)",   210, 280, 638, 658),
    ("第1希望オークション",   40, 320, 665, 680),
    ("第2希望オークション",   40, 320, 678, 695),
    ("受付番号",             40, 330, 694, 715),
    ("会員No",              320, 580, 665, 680),
    ("出品店名",             320, 580, 680, 700),
    ("担当者",              320, 580, 700, 720),
    ("連絡先",              320, 580, 718, 738),
    ("希望価格",            430, 580, 746, 770),
    ("スタート価格",         430, 580, 786, 808),
    ("AA回",                50, 100, 793, 812),
    ("出品No",              110, 200, 793, 812),
    ("セールスポイント",     360, 580, 190, 300),
]

EQUIPMENT = {"純正品SR", "純正品カワ", "純AW", "PS", "PW", "TV", "ナビ", "エアB"}
FIELD_NAMES = [f[0] for f in FIELDS]

# ===================================================================
# 2. PDF → dict
# ===================================================================
def _in_box(word, x_min, x_max, y_min, y_max):
    cx = (word["x0"] + word["x1"]) / 2
    cy = (word["top"] + word["bottom"]) / 2
    return x_min <= cx <= x_max and y_min <= cy <= y_max


def extract_fields(pdf_path):
    with pdfplumber.open(pdf_path) as pdf:
        words = pdf.pages[0].extract_words()

    result = {}
    for (field_name, x0, x1, y0, y1) in FIELDS:
        matched = [w for w in words if _in_box(w, x0, x1, y0, y1)]
        matched.sort(key=lambda w: (round(w["top"] / 8), w["x0"]))
        raw = " ".join(w["text"] for w in matched).strip()

        if field_name == "受付番号":
            result[field_name] = re.sub(r"受付番号[：:]", "", raw).strip()
        elif field_name in ("第1希望オークション", "第2希望オークション"):
            result[field_name] = re.sub(r"第[12１２]希望[：:]?", "", raw).strip()
        elif field_name == "出品店名":
            m = re.match(r"(M-\d+)\s*(.*)", raw)
            if m:
                result["会員No"] = m.group(1).strip()
                result[field_name] = m.group(2).strip()
            else:
                result[field_name] = raw
        elif field_name == "会員No":
            if "会員No" not in result:
                result[field_name] = raw
        elif field_name == "走行距離(km)":
            result[field_name] = raw.replace(" km", "").replace("km", "").strip()
        elif field_name == "希望価格":
            digits = re.sub(r"\s+", "", raw)
            if digits.isdigit() and len(digits) <= 4:
                result[field_name] = f"{int(digits) * 1000:,}円以上"
            else:
                result[field_name] = raw
        elif field_name in EQUIPMENT:
            result[field_name] = "有" if raw else ""
        else:
            result[field_name] = raw

    return result


# ===================================================================
# 3. 複数PDF → Excel（1行目=ヘッダー、2行目以降=各PDF）
# ===================================================================
def build_excel(all_data, output_path):
    wb = openpyxl.Workbook()
    ws = wb.active
    ws.title = "出品依頼票一覧"

    # --- スタイル定義 ---
    header_font = Font(name="Arial", bold=True, size=10, color="FFFFFF")
    header_fill = PatternFill("solid", start_color="2F5496")
    value_font  = Font(name="Arial", size=10)
    even_fill   = PatternFill("solid", start_color="EBF3FF")
    odd_fill    = PatternFill("solid", start_color="FFFFFF")
    thin        = Side(style="thin", color="AAAAAA")
    border      = Border(left=thin, right=thin, top=thin, bottom=thin)
    c_align     = Alignment(horizontal="center", vertical="center", wrap_text=True)
    l_align     = Alignment(horizontal="left",   vertical="center", wrap_text=True)

    # --- ヘッダー行 ---
    headers = ["No", "ファイル名"] + FIELD_NAMES
    for col, h in enumerate(headers, start=1):
        cell = ws.cell(row=1, column=col, value=h)
        cell.font      = header_font
        cell.fill      = header_fill
        cell.border    = border
        cell.alignment = c_align

    # --- データ行 ---
    for row_idx, row_data in enumerate(all_data, start=2):
        fill = even_fill if row_idx % 2 == 0 else odd_fill

        no_cell = ws.cell(row=row_idx, column=1, value=row_idx - 1)
        no_cell.font, no_cell.fill, no_cell.border, no_cell.alignment = \
            value_font, fill, border, c_align

        fn_cell = ws.cell(row=row_idx, column=2, value=row_data.get("__filename__", ""))
        fn_cell.font, fn_cell.fill, fn_cell.border, fn_cell.alignment = \
            value_font, fill, border, l_align

        for col_offset, field_name in enumerate(FIELD_NAMES, start=3):
            val = row_data.get(field_name, "")
            cell = ws.cell(row=row_idx, column=col_offset, value=val)
            cell.font, cell.fill, cell.border, cell.alignment = \
                value_font, fill, border, l_align

    # --- 列幅の自動調整 ---
    col_widths = {1: 6, 2: 25}
    for col_offset, field_name in enumerate(FIELD_NAMES, start=3):
        max_len = len(field_name)
        for row_data in all_data:
            val = row_data.get(field_name, "")
            max_len = max(max_len, len(val))
        col_widths[col_offset] = min(max_len * 1.8 + 2, 40)

    for col, width in col_widths.items():
        ws.column_dimensions[get_column_letter(col)].width = width

    ws.row_dimensions[1].height = 40
    ws.freeze_panes = "A2"

    wb.save(output_path)


# ===================================================================
# 4. メイン
# ===================================================================
def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("pdfs", nargs="+", help="入力PDFファイルパス（複数可）")
    parser.add_argument("--output", required=True, help="出力Excelファイルパス")
    args = parser.parse_args()

    all_data = []
    errors   = []

    for pdf_path in args.pdfs:
        try:
            data = extract_fields(pdf_path)
            data["__filename__"] = Path(pdf_path).name
            all_data.append(data)
        except Exception as e:
            errors.append({"file": pdf_path, "error": str(e)})

    if not all_data:
        result = {"status": "error", "message": "処理できたPDFが0件です", "errors": errors}
        print(json.dumps(result, ensure_ascii=False))
        sys.exit(1)

    build_excel(all_data, args.output)

    result = {
        "status":    "ok",
        "processed": len(all_data),
        "errors":    errors,
        "output":    args.output,
    }
    print(json.dumps(result, ensure_ascii=False))


if __name__ == "__main__":
    main()