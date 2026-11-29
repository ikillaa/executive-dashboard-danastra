<?php
class CatBoostEngine {
    public static function predictBatch(array $rows) {
        $script_path = __DIR__ . DIRECTORY_SEPARATOR . "run_catboost.py";
        $temp_json   = __DIR__ . DIRECTORY_SEPARATOR . "temp_" . uniqid() . ".json";

        file_put_contents($temp_json, json_encode($rows, JSON_UNESCAPED_UNICODE));

        $python_candidates = ['python', 'py'];
        $local_appdata = getenv('LOCALAPPDATA');
        if ($local_appdata) {
            foreach (glob($local_appdata . '\Programs\Python\Python*\python.exe') as $p) {
                $python_candidates[] = '"' . $p . '"';
            }
        }

        $decoded = null;
        $last_output = "";

        foreach ($python_candidates as $py_cmd) {
            $cmd = $py_cmd . " " . escapeshellarg($script_path) . " " . escapeshellarg($temp_json) . " 2>&1";
            $output = shell_exec($cmd);
            $last_output = trim((string)$output);

            if (preg_match('/\{.*"status"\s*:\s*"success".*\}/s', $last_output, $matches)) {
                $decoded = json_decode($matches[0], true);
                break;
            }
        }

        if (file_exists($temp_json)) {
            @unlink($temp_json);
        }

        if (is_array($decoded) && isset($decoded['data'])) {
            return $decoded['data'];
        }

        throw new Exception("Gagal mengeksekusi Catboost_Danastra.cbm: " . $last_output);
    }

    public static function predict(array $single_input) {
        $res = self::predictBatch([$single_input]);
        return $res[0];
    }
}
?>