import sys
import os
import re
import json
import numpy as np
import pandas as pd
from catboost import CatBoostClassifier, Pool


def bersihkan_angka(val):
    if pd.isna(val):
        return 0.0
    if isinstance(val, (int, float, np.number)):
        return float(val)

    s = str(val).strip()
    s = re.sub(r'(?i)rp|\s+', '', s)
    if s in ['', '-', 'NAN', 'NONE']:
        return 0.0

    if '.' in s and ',' in s:
        if s.rfind(',') > s.rfind('.'):
            s = s.replace('.', '').replace(',', '.')
        else:
            s = s.replace(',', '')
    elif re.match(r'^-?[1-9]\d{0,2}(,\d{3})+$', s):
        s = s.replace(',', '')
    elif re.match(r'^-?[1-9]\d{0,2}(\.\d{3})+$', s):
        s = s.replace('.', '')
    elif ',' in s:
        s = s.replace(',', '.')

    try:
        return float(s)
    except ValueError:
        return 0.0


def main():
    try:
        if len(sys.argv) < 2 or not os.path.exists(sys.argv[1]):
            print(json.dumps({"status": "error", "message": "File input JSON tidak ditemukan"}))
            return

        with open(sys.argv[1], 'r', encoding='utf-8') as f:
            records = json.load(f)

        if not records:
            print(json.dumps({"status": "success", "data": []}))
            return

        df_input = pd.DataFrame(records)
        df_input.columns = [str(c).strip().upper() for c in df_input.columns]

        base_dir   = os.path.dirname(os.path.abspath(__file__))
        model_path = os.path.join(base_dir, 'Catboost_Danastra.cbm')
        json_path  = os.path.join(base_dir, 'katalog_danastra.json')

        # 22 Fitur Dasar Model (14 Numerik + 8 Kategorikal)
        fitur_numerik_asli = [
            'PRINCIPAL', 'NET_DP', 'GRS_DP', 'TOP', 'OBJ_PRICE', 'OBJ_TAHUN',
            'MONTH_INST', 'HARGA_PASAR', 'HARGA_TAKSASI', 'MAX_PEMBIAYAAN',
            'TENOR', 'AP_NET_INVOICE_AMOUNT', 'AP_TOTAL_INVOICE_AMOUNT', 'PINJAMAN'
        ]
        fitur_kategorikal = [
            'OBJ_DESC', 'OBJ_BRAND', 'SERV_OFFICE_CODE', 'RO_TYPE',
            'OCPT_DESC', 'BPKB_SAME_NAME', 'LAST_BU', 'ZIP_CODE'
        ]

        if os.path.exists(json_path):
            with open(json_path, 'r', encoding='utf-8') as jf:
                katalog = json.load(jf)
                fitur_kategorikal = [
                    c for c in katalog.get('fitur_kategorikal', fitur_kategorikal)
                    if c != 'SIP_GRADE'
                ]

        # Pembersihan 14 fitur numerik dasar
        for col in fitur_numerik_asli:
            if col not in df_input.columns:
                df_input[col] = 0.0
            else:
                df_input[col] = df_input[col].apply(bersihkan_angka)

        # Fallback kolom numerik jika ada nilai kosong/nol
        df_input['PRINCIPAL']               = np.where(df_input['PRINCIPAL'] > 0, df_input['PRINCIPAL'], df_input['PINJAMAN'])
        df_input['TOP']                     = np.where(df_input['TOP'] > 0, df_input['TOP'], df_input['TENOR'])
        df_input['OBJ_PRICE']               = np.where(df_input['OBJ_PRICE'] > 0, df_input['OBJ_PRICE'], df_input['HARGA_TAKSASI'] * 1.1)
        df_input['HARGA_PASAR']             = np.where(df_input['HARGA_PASAR'] > 0, df_input['HARGA_PASAR'], df_input['OBJ_PRICE'] * 0.95)
        df_input['AP_NET_INVOICE_AMOUNT']   = np.where(df_input['AP_NET_INVOICE_AMOUNT'] > 0, df_input['AP_NET_INVOICE_AMOUNT'], df_input['PINJAMAN'])
        df_input['AP_TOTAL_INVOICE_AMOUNT'] = np.where(df_input['AP_TOTAL_INVOICE_AMOUNT'] > 0, df_input['AP_TOTAL_INVOICE_AMOUNT'], df_input['PRINCIPAL'])

        # 4 Fitur Proksi (Feature Engineering)
        df_input['Usia_Kendaraan']    = np.clip(2026 - np.where(df_input['OBJ_TAHUN'] > 1990, df_input['OBJ_TAHUN'], 2021), 0, 12)
        df_input['LTV_Taksasi']       = df_input['PRINCIPAL'] / (df_input['HARGA_TAKSASI'] + 1.0)
        df_input['Utilisasi_Plafon']  = df_input['PINJAMAN'] / (df_input['MAX_PEMBIAYAAN'] + 1.0)
        df_input['Installment_Ratio'] = df_input['MONTH_INST'] / (df_input['PRINCIPAL'] + 1.0)

        fitur_numerik = fitur_numerik_asli + [
            'Usia_Kendaraan', 'LTV_Taksasi', 'Utilisasi_Plafon', 'Installment_Ratio'
        ]
        semua_fitur = fitur_numerik + fitur_kategorikal

        # Standarisasi 8 fitur kategorikal model
        for col in fitur_kategorikal:
            if col not in df_input.columns:
                df_input[col] = 'BLANK'
            df_input[col] = (
                df_input[col].astype(str).str.strip().str.upper()
                .str.replace(r'\.0$', '', regex=True)
                .replace({'NAN': 'BLANK', 'NONE': 'BLANK', '': 'BLANK', 'NULL': 'BLANK'})
            )

        df_input['RO_TYPE'] = np.where(
            df_input['RO_TYPE'].isin(['BLANK', '0', 'NEW', 'NEW CUST', 'NEW_CUST', 'NON RO', 'NON-RO']),
            'NEW CUST', df_input['RO_TYPE']
        )
        df_input['BPKB_SAME_NAME'] = np.where(
            df_input['BPKB_SAME_NAME'].isin(['D', 'DIFFERENT', 'TIDAK', 'NO', 'N', '0']),
            'D', 'S'
        )

        # Baca SIP_GRADE asli untuk tampilan kolom tabel & Export Excel
        if 'SIP_GRADE' not in df_input.columns:
            df_input['SIP_GRADE'] = 'BLANK'
        df_input['SIP_GRADE'] = (
            df_input['SIP_GRADE'].astype(str).str.strip().str.upper()
            .str.replace(r'\.0$', '', regex=True)
            .replace({'NAN': 'BLANK', 'NONE': 'BLANK', '': 'BLANK', '0': 'BLANK', 'NULL': 'BLANK'})
        )

        model = CatBoostClassifier()
        model.load_model(model_path)

        if hasattr(model, 'feature_names_') and model.feature_names_:
            semua_fitur = list(model.feature_names_)
            for f in semua_fitur:
                if f not in df_input.columns:
                    df_input[f] = 0.0 if f in fitur_numerik else 'BLANK'

        cat_cols_model = [c for c in fitur_kategorikal if c in semua_fitur]
        X_pred = Pool(df_input[semua_fitur], cat_features=cat_cols_model)
        probs  = model.predict_proba(X_pred)
        map_balik = {0: 'BAD', 1: 'MEDIUM', 2: 'GOOD', 3: 'GOOD LOYAL'}

        hasil_akhir = []
        for i in range(len(df_input)):
            p          = np.array(probs[i], dtype=float)
            kelas_idx  = int(np.argmax(p))
            kelas_teks = map_balik.get(kelas_idx, 'MEDIUM')
            conf       = round(float(p[kelas_idx] * 100.0), 2)

            ro_t   = str(df_input['RO_TYPE'].iloc[i]).upper()
            sip_g  = str(df_input['SIP_GRADE'].iloc[i]).upper()
            util_p = float(df_input['Utilisasi_Plafon'].iloc[i] * 100.0)
            ltv_p  = float(df_input['LTV_Taksasi'].iloc[i] * 100.0)
            angs   = int(float(df_input['MONTH_INST'].iloc[i]))

            label_ro = f"{ro_t} (SIP:{sip_g})" if sip_g != 'BLANK' else f"RO:{ro_t}"

            hasil_akhir.append({
                'Prediksi_Risiko': kelas_teks,
                'Kepastian_Persen': conf,
                'Info_Fitur': f"{label_ro} | Util:{round(util_p, 1)}% | LTV:{round(ltv_p, 1)}% | Angs:Rp{angs:,}"
            })

        print(json.dumps({"status": "success", "data": hasil_akhir}))

    except Exception as e:
        print(json.dumps({"status": "error", "message": str(e)}))


if __name__ == '__main__':
    main()