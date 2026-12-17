<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AiInsight;
use App\Models\Expense;
use App\Models\Income;
use App\Models\Receivable;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

class AiController extends Controller
{
    private const DAY_NAMES_ID = [
        0 => 'Senin',
        1 => 'Selasa',
        2 => 'Rabu',
        3 => 'Kamis',
        4 => 'Jumat',
        5 => 'Sabtu',
        6 => 'Minggu',
    ];

    private const MONTH_SHORT_ID = [
        1 => 'Jan',
        2 => 'Feb',
        3 => 'Mar',
        4 => 'Apr',
        5 => 'Mei',
        6 => 'Jun',
        7 => 'Jul',
        8 => 'Agu',
        9 => 'Sep',
        10 => 'Okt',
        11 => 'Nov',
        12 => 'Des',
    ];

    public function insight(Request $request)
    {
        $periodType = $request->query('period_type', 'monthly');
        $month = $request->query('month', Carbon::now()->format('Y-m'));
        $date = $request->query('date', Carbon::now()->format('Y-m-d'));
        $dataSource = $request->query('data_source');
        $horizonDays = max(1, min(7, (int) $request->query('horizon_days', 3)));
        $isRefresh = $request->boolean('refresh', false);

        // 1. Cari tanggal transaksi terbaru sebagai basis time-series (hindari window kosong bila filter bulan ke depan)
        $latestQuery = Income::query();
        if ($dataSource && $dataSource !== 'ALL') {
            $latestQuery->where('data_source', $dataSource);
        }
        $latestIncomeRaw = $latestQuery->max('date');

        $historyEndDate = $latestIncomeRaw
            ? Carbon::parse(substr((string) $latestIncomeRaw, 0, 10))
            : Carbon::parse($date);
        $historyStartDate = $historyEndDate->copy()->subDays(13); // 14 hari kalender berurutan (>= 7 lag minimum)

        $histQuery = Income::select([
            'date',
            'water_type',
            'ro_quantity',
            'bs_quantity',
            'quantity',
            'amount',
        ])
            ->whereDate('date', '>=', $historyStartDate->format('Y-m-d'))
            ->whereDate('date', '<=', $historyEndDate->format('Y-m-d'));

        if ($dataSource && $dataSource !== 'ALL') {
            $histQuery->where('data_source', $dataSource);
        }

        $histRows = $histQuery->get();

        $dailyTx = [];
        $dailyGalon = [];
        $totalMineralGalon = 0.0;
        $totalRoGalon = 0.0;
        $totalAmount = 0.0;
        $totalGalonSum = 0.0;

        foreach ($histRows as $row) {
            $d = substr((string) $row->getRawOriginal('date'), 0, 10)
                ?: Carbon::parse($row->date)->format('Y-m-d');
            $roQty = (float) ($row->ro_quantity ?? 0);
            $bsQty = (float) ($row->bs_quantity ?? 0);
            $qty = (float) ($row->quantity ?? 0);
            $amt = (float) ($row->amount ?? 0);

            if ($roQty > 0 || $bsQty > 0) {
                $rowGalon = $roQty + $bsQty;
                $totalRoGalon += $roQty;
                $totalMineralGalon += $bsQty;
            } else {
                $rowGalon = $qty > 0 ? $qty : 1.0;
                if (str_contains((string) $row->water_type, 'RO')) {
                    $totalRoGalon += $rowGalon;
                } else {
                    $totalMineralGalon += $rowGalon;
                }
            }

            $dailyTx[$d] = ($dailyTx[$d] ?? 0) + 1;
            $dailyGalon[$d] = ($dailyGalon[$d] ?? 0.0) + $rowGalon;
            $totalAmount += $amt;
            $totalGalonSum += $rowGalon;
        }

        $recentHistory = [];
        $cursor = $historyStartDate->copy();
        while ($cursor->lte($historyEndDate)) {
            $dStr = $cursor->format('Y-m-d');
            $recentHistory[] = [
                'tanggal' => $dStr,
                'jumlah_transaksi' => (float) ($dailyTx[$dStr] ?? 0),
                'total_galon' => round((float) ($dailyGalon[$dStr] ?? 0.0), 2),
            ];
            $cursor->addDay();
        }

        $mineralRatio = $totalGalonSum > 0 ? ($totalMineralGalon / $totalGalonSum) : 0.72;
        $roRatio = 1.0 - $mineralRatio;
        $avgPricePerGalon = $totalGalonSum > 0 ? ($totalAmount / $totalGalonSum) : 4300.0;

        // 2. Hitung ringkasan keuangan periode terpilih (atau periode data aktif bila periode filter kosong)
        $summaryPayload = $this->buildFinancialInsightPayload(
            $periodType,
            $month,
            $date,
            $dataSource,
            $historyEndDate
        );

        // 3. Jalankan prediksi (Prioritas 1: Python FastAPI Service; Fallback: Exported Random Forest JSON)
        $aiBaseUrl = rtrim((string) config('services.ai.url'), '/');
        $predictTimeout = (int) config('services.ai.timeout', 5);
        $insightTimeout = (int) config('services.ai.insight_timeout', 12);

        $predictionEngine = 'exported_rf_model';
        $modelUsed = 'Random Forest Regressor';
        $avgGalonPerTx = 3.46;
        $evaluationTable = [];
        $rawPredictions = null;
        $serviceNotices = [];

        if ($aiBaseUrl !== '') {
            try {
                $predictResp = Http::timeout($predictTimeout)->post("{$aiBaseUrl}/predict", [
                    'recent_history' => $recentHistory,
                    'horizon_days' => $horizonDays,
                ]);

                if ($predictResp->successful()) {
                    $body = $predictResp->json();
                    if (!empty($body['predictions']) && is_array($body['predictions'])) {
                        $rawPredictions = $body['predictions'];
                        $modelUsed = (string) ($body['model_used'] ?? 'Random Forest Regressor');
                        $avgGalonPerTx = (float) ($body['avg_galon_per_tx'] ?? 3.46);
                        $evaluationTable = is_array($body['evaluation_table'] ?? null) ? $body['evaluation_table'] : [];
                        $predictionEngine = 'python_fastapi';
                    }
                } else {
                    $serviceNotices[] = 'Layanan prediksi Python merespons status ' . $predictResp->status() . ', beralih ke model cadangan lokal.';
                }
            } catch (\Throwable) {
                $serviceNotices[] = 'Layanan prediksi Python sedang tidak terjangkau, menggunakan model cadangan yang sama secara otomatis.';
            }
        }

        if ($rawPredictions === null) {
            $rfResult = $this->predictWithExportedRandomForest($recentHistory, $horizonDays);
            $rawPredictions = $rfResult['predictions'];
            $modelUsed = $rfResult['model_used'];
            $avgGalonPerTx = $rfResult['avg_galon_per_tx'];
            $evaluationTable = $rfResult['evaluation_table'];
        }

        // Lengkapi prediksi dengan rincian jenis air & estimasi omzet
        $predictions = array_map(function ($item) use ($mineralRatio, $roRatio, $avgPricePerGalon) {
            $carbonDate = Carbon::parse($item['tanggal']);
            $dayIdx = ((int) $carbonDate->dayOfWeekIso) - 1; // 0=Mon..6=Sun
            $totalGalon = (float) ($item['estimasi_total_galon'] ?? 0);
            $mineralGalon = (int) round($totalGalon * $mineralRatio);
            $roGalon = max(0, (int) round($totalGalon) - $mineralGalon);
            if ($totalGalon > 0 && $roRatio > 0.05 && $roGalon === 0) {
                $roGalon = max(1, (int) round($totalGalon * $roRatio));
                $mineralGalon = max(0, (int) round($totalGalon) - $roGalon);
            }

            return [
                'tanggal' => $item['tanggal'],
                'hari' => $item['hari'] ?? $carbonDate->format('l'),
                'hari_id' => self::DAY_NAMES_ID[$dayIdx] ?? $carbonDate->format('l'),
                'prediksi_jumlah_transaksi' => round((float) ($item['prediksi_jumlah_transaksi'] ?? 0), 1),
                'estimasi_total_galon' => round($totalGalon, 1),
                'estimasi_galon_mineral' => $mineralGalon,
                'estimasi_galon_ro' => $roGalon,
                'estimasi_omzet_rp' => (int) round($totalGalon * $avgPricePerGalon),
            ];
        }, $rawPredictions);

        $tomorrow = $predictions[0] ?? null;
        if ($tomorrow) {
            $summaryPayload['prediksi_besok_transaksi'] = $tomorrow['prediksi_jumlah_transaksi'];
            $summaryPayload['prediksi_besok_galon'] = $tomorrow['estimasi_total_galon'];
        }

        // 4. Hasilkan Financial Insight (Prioritas 1: Python /generate-insight Gemini; Prioritas 2: Gemini langsung jika key ada; Fallback: Analisis berbasis data DB)
        $insight = null;
        $insightEngine = 'data_driven_summary';

        if ($aiBaseUrl !== '') {
            try {
                $insightResp = Http::timeout($insightTimeout)->post("{$aiBaseUrl}/generate-insight", $summaryPayload);
                if ($insightResp->successful()) {
                    $body = $insightResp->json();
                    if (!empty($body['insight']) && is_array($body['insight'])) {
                        $insight = $body['insight'];
                        $insightEngine = 'python_gemini';
                    }
                }
            } catch (\Throwable) {
                // Lanjutkan ke fallback Gemini langsung atau ringkasan deterministik
            }
        }

        if ($insight === null) {
            $geminiKey = (string) config('services.ai.gemini_api_key');
            if ($geminiKey !== '') {
                $geminiError = null;
                $insight = $this->callGeminiDirectly($geminiKey, $summaryPayload, $geminiError);
                if ($insight !== null) {
                    $insightEngine = 'gemini_direct';
                } elseif ($geminiError !== null) {
                    $serviceNotices[] = $geminiError;
                }
            }
        }

        if ($insight === null) {
            $insight = $this->buildDeterministicInsight($summaryPayload, $tomorrow);
        }

        $rfEval = collect($evaluationTable)->firstWhere('Model', $modelUsed)
            ?? ($evaluationTable[0] ?? ['Model' => $modelUsed, 'MAE' => 3.636, 'RMSE' => 4.517, 'MAPE (%)' => 22.55, 'sMAPE (%)' => 19.18]);

        $financialContext = [
            'periode' => $summaryPayload['periode'],
            'total_pemasukan_rp' => $summaryPayload['total_pemasukan_rp'],
            'total_pengeluaran_rp' => $summaryPayload['total_pengeluaran_rp'],
            'laba_bersih_rp' => $summaryPayload['laba_bersih_rp'],
            'total_piutang_aktif_rp' => $summaryPayload['total_piutang_aktif_rp'],
        ];

        $persistence = $this->persistInsightHistory([
            'period_type' => $periodType,
            'periode' => $summaryPayload['periode'],
            'reference_date' => $historyEndDate->format('Y-m-d'),
            'prediction_engine' => $predictionEngine,
            'insight_engine' => $insightEngine,
            'model_used' => $modelUsed,
            'predicted_tomorrow_tx' => $tomorrow ? (float) $tomorrow['prediksi_jumlah_transaksi'] : null,
            'predicted_tomorrow_galon' => $tomorrow ? (float) $tomorrow['estimasi_total_galon'] : null,
            'predictions' => $predictions,
            'insight' => $insight,
            'financial_context' => $financialContext,
            'is_refresh' => $isRefresh,
        ]);

        return response()->json([
            'data' => [
                'prediction_engine' => $predictionEngine,
                'insight_engine' => $insightEngine,
                'model_used' => $modelUsed,
                'avg_galon_per_tx' => $avgGalonPerTx,
                'model_metrics' => $rfEval,
                'evaluation_table' => $evaluationTable,
                'history_window' => [
                    'start' => $historyStartDate->format('Y-m-d'),
                    'end' => $historyEndDate->format('Y-m-d'),
                    'days' => count($recentHistory),
                    'mineral_ratio' => round($mineralRatio, 4),
                    'ro_ratio' => round($roRatio, 4),
                    'avg_price_per_galon' => (int) round($avgPricePerGalon),
                ],
                'predictions' => $predictions,
                'insight' => $insight,
                'financial_context' => $financialContext,
                'saved_insight_id' => $persistence['saved_id'],
                'history_count' => $persistence['history_count'],
                'recent_history' => $persistence['recent_history'],
                'status_notice' => !empty($serviceNotices) ? implode(' ', array_unique($serviceNotices)) : null,
                'disclaimer' => 'Hasil analisis ini merupakan estimasi bantuan operasional, bukan angka pembukuan resmi.',
            ],
        ], 200);
    }

    public function history(Request $request)
    {
        $limit = max(1, min(30, (int) $request->query('limit', 10)));

        if (!$this->ensureAiInsightsTable()) {
            return response()->json([
                'data' => [],
                'message' => 'Tabel riwayat analisis AI belum tersedia.',
            ], 200);
        }

        try {
            $rows = AiInsight::orderBy('created_at', 'desc')
                ->limit($limit)
                ->get()
                ->map(fn (AiInsight $row) => $this->serializeHistoryItem($row))
                ->values();

            return response()->json([
                'data' => $rows,
            ], 200);
        } catch (\Throwable) {
            return response()->json([
                'data' => [],
                'message' => 'Gagal membaca riwayat analisis AI dari database.',
            ], 200);
        }
    }

    private function buildFinancialInsightPayload(
        string $periodType,
        string $month,
        string $date,
        ?string $dataSource,
        Carbon $latestIncomeDate
    ): array {
        $startDate = null;
        $endDate = null;

        if ($periodType === 'daily') {
            $startDate = Carbon::parse($date)->format('Y-m-d');
            $endDate = $startDate;
        } elseif ($periodType === 'weekly') {
            $ref = Carbon::parse($date);
            $startDate = $ref->copy()->startOfWeek(Carbon::MONDAY)->format('Y-m-d');
            $endDate = $ref->copy()->endOfWeek(Carbon::SUNDAY)->format('Y-m-d');
        } elseif ($periodType === 'monthly') {
            $mStart = Carbon::createFromFormat('Y-m', $month)->startOfMonth();
            $startDate = $mStart->format('Y-m-d');
            $endDate = $mStart->copy()->endOfMonth()->format('Y-m-d');
        }

        $incomeSumQuery = Income::query();
        $expenseQuery = Expense::select(['category', 'amount']);

        if ($startDate && $endDate) {
            $incomeSumQuery->whereDate('date', '>=', $startDate)->whereDate('date', '<=', $endDate);
            $expenseQuery->whereDate('date', '>=', $startDate)->whereDate('date', '<=', $endDate);
        }
        if ($dataSource && $dataSource !== 'ALL') {
            $incomeSumQuery->where('data_source', $dataSource);
            $expenseQuery->where('data_source', $dataSource);
        }

        $totalIncome = (float) $incomeSumQuery->sum('amount');
        $expenses = $expenseQuery->get();

        // Jika periode yang dipilih belum memiliki transaksi sama sekali, gunakan 7 hari terakhir dari data aktif
        if ($totalIncome <= 0 && $expenses->isEmpty()) {
            $endDate = $latestIncomeDate->format('Y-m-d');
            $startDate = $latestIncomeDate->copy()->subDays(6)->format('Y-m-d');

            $fallbackInc = Income::whereDate('date', '>=', $startDate)->whereDate('date', '<=', $endDate);
            $fallbackExp = Expense::select(['category', 'amount'])->whereDate('date', '>=', $startDate)->whereDate('date', '<=', $endDate);
            if ($dataSource && $dataSource !== 'ALL') {
                $fallbackInc->where('data_source', $dataSource);
                $fallbackExp->where('data_source', $dataSource);
            }
            $totalIncome = (float) $fallbackInc->sum('amount');
            $expenses = $fallbackExp->get();
        }

        $expMap = [];
        $expOperationalMap = [];
        $totalExpense = 0.0;
        foreach ($expenses as $exp) {
            $cat = $exp->category ?: 'Lainnya';
            $amt = (float) ($exp->amount ?? 0);
            $totalExpense += $amt;
            $expMap[$cat] = ($expMap[$cat] ?? 0.0) + $amt;

            if (!str_contains(strtolower($cat), 'non-operasional')) {
                $expOperationalMap[$cat] = ($expOperationalMap[$cat] ?? 0.0) + $amt;
            }
        }

        // Prioritaskan kategori pengeluaran operasional murni agar sorotan biaya tepat sasaran
        $sourceExpMap = !empty($expOperationalMap) ? $expOperationalMap : $expMap;
        arsort($sourceExpMap);

        $rincianPengeluaran = [];
        foreach ($sourceExpMap as $cat => $amt) {
            $rincianPengeluaran[] = [
                'kategori' => $cat,
                'total_rp' => round($amt, 0),
            ];
        }

        $receivablesQuery = Receivable::select(['customer_name', 'remaining_amount'])
            ->where('status', 'Belum Lunas')
            ->where('remaining_amount', '>', 0)
            ->orderBy('remaining_amount', 'desc');
        if ($dataSource && $dataSource !== 'ALL') {
            $receivablesQuery->where('data_source', $dataSource);
        }
        $activeReceivables = $receivablesQuery->get();
        $totalPiutang = (float) $activeReceivables->sum('remaining_amount');

        $topPiutang = $activeReceivables->take(5)->map(fn ($r) => [
            'nama_pelanggan' => $r->customer_name ?: 'Pelanggan',
            'nominal_piutang' => round((float) $r->remaining_amount, 0),
        ])->values()->all();

        $periodeStr = ($startDate && $endDate)
            ? ($startDate === $endDate
                ? $this->formatShortDateId($startDate)
                : $this->formatShortDateId($startDate) . ' – ' . $this->formatShortDateId($endDate))
            : 'Keseluruhan Periode';

        return [
            'periode' => $periodeStr,
            'total_pemasukan_rp' => round($totalIncome, 0),
            'total_pengeluaran_rp' => round($totalExpense, 0),
            'laba_bersih_rp' => round($totalIncome - $totalExpense, 0),
            'rincian_pengeluaran' => $rincianPengeluaran,
            'total_piutang_aktif_rp' => round($totalPiutang, 0),
            'daftar_piutang_terbesar' => $topPiutang,
        ];
    }

    /**
     * Evaluasi identik RandomForestRegressor scikit-learn dari model_artifacts.joblib yang diekspor ke JSON.
     */
    private function predictWithExportedRandomForest(array $recentHistory, int $horizonDays): array
    {
        $path = resource_path('ai/rf_model_artifacts.json');
        if (!file_exists($path)) {
            throw new \RuntimeException('File model AI (rf_model_artifacts.json) tidak ditemukan.');
        }

        $artifacts = json_decode(file_get_contents($path), true);
        if (!is_array($artifacts) || empty($artifacts['trees'])) {
            throw new \RuntimeException('Struktur model AI tidak valid.');
        }

        $featureCols = $artifacts['feature_cols'];
        $avgGalonPerTx = (float) ($artifacts['avg_galon_per_tx'] ?? 3.46);
        $trees = $artifacts['trees'];

        usort($recentHistory, fn ($a, $b) => strcmp($a['tanggal'], $b['tanggal']));

        $txSeries = [];
        $galonSeries = [];
        foreach ($recentHistory as $item) {
            $tx = (float) ($item['jumlah_transaksi'] ?? 0);
            $gal = isset($item['total_galon']) && $item['total_galon'] !== null
                ? (float) $item['total_galon']
                : ($tx * $avgGalonPerTx);
            $txSeries[] = $tx;
            $galonSeries[] = $gal;
        }

        $lastDate = Carbon::parse($recentHistory[count($recentHistory) - 1]['tanggal']);
        $predictions = [];

        for ($step = 1; $step <= $horizonDays; $step++) {
            $targetDate = $lastDate->copy()->addDays($step);
            $dow = ((int) $targetDate->dayOfWeekIso) - 1; // Python pandas dayofweek: Monday=0 .. Sunday=6
            $isWeekend = $dow >= 5 ? 1 : 0;
            $dom = (int) $targetDate->day;

            $nTx = count($txSeries);
            $nGal = count($galonSeries);

            $last3 = array_slice($txSeries, -3);
            $last7 = array_slice($txSeries, -7);
            $galLast7 = array_slice($galonSeries, -7);

            $mean3 = array_sum($last3) / max(1, count($last3));
            $mean7 = array_sum($last7) / max(1, count($last7));
            $galMean7 = array_sum($galLast7) / max(1, count($galLast7));

            // np.std(..., ddof=1)
            $std7 = 0.0;
            if (count($last7) > 1) {
                $sqSum = 0.0;
                foreach ($last7 as $val) {
                    $sqSum += ($val - $mean7) ** 2;
                }
                $std7 = sqrt($sqSum / (count($last7) - 1));
            }

            $featureMap = [
                'day_of_week' => (float) $dow,
                'is_weekend' => (float) $isWeekend,
                'day_of_month' => (float) $dom,
                'lag_1' => (float) $txSeries[$nTx - 1],
                'lag_2' => (float) $txSeries[$nTx - 2],
                'lag_3' => (float) $txSeries[$nTx - 3],
                'lag_7' => (float) $txSeries[$nTx - 7],
                'rolling_mean_3' => (float) $mean3,
                'rolling_mean_7' => (float) $mean7,
                'rolling_std_7' => (float) $std7,
                'galon_lag_1' => (float) $galonSeries[$nGal - 1],
                'galon_rolling_7' => (float) $galMean7,
            ];

            // Scikit-learn mengonversi X ke float32 sebelum membandingkan threshold node
            $xVec = [];
            foreach ($featureCols as $col) {
                $val = (float) ($featureMap[$col] ?? 0.0);
                $packed = pack('f', $val);
                $unpacked = unpack('f', $packed);
                $xVec[] = (float) $unpacked[1];
            }

            $treeSum = 0.0;
            $treeCount = count($trees);
            foreach ($trees as $tr) {
                $node = 0;
                $left = $tr['l'];
                $right = $tr['r'];
                $feat = $tr['f'];
                $thresh = $tr['t'];
                $valArr = $tr['v'];

                while ($left[$node] !== -1) {
                    $node = ($xVec[$feat[$node]] <= $thresh[$node]) ? $left[$node] : $right[$node];
                }
                $treeSum += $valArr[$node];
            }

            $predTx = max(0.0, $treeSum / max(1, $treeCount));
            $predGalon = $predTx * $avgGalonPerTx;

            $predictions[] = [
                'tanggal' => $targetDate->format('Y-m-d'),
                'hari' => $targetDate->format('l'),
                'prediksi_jumlah_transaksi' => round($predTx, 1),
                'estimasi_total_galon' => round($predGalon, 1),
            ];

            $txSeries[] = $predTx;
            $galonSeries[] = $predGalon;
        }

        return [
            'model_used' => (string) ($artifacts['model_name'] ?? 'Random Forest Regressor'),
            'avg_galon_per_tx' => $avgGalonPerTx,
            'evaluation_table' => is_array($artifacts['evaluation_table'] ?? null) ? $artifacts['evaluation_table'] : [],
            'predictions' => $predictions,
        ];
    }

    private function callGeminiDirectly(string $apiKey, array $payload, ?string &$errorNotice = null): ?array
    {
        // Urutan prioritas model yang aktif & tervalidasi untuk API key tanpa memicu 404/timeout panjang
        $models = [
            'gemini-3.5-flash-lite',
            'gemini-flash-lite-latest',
            'gemini-3.1-flash-lite',
            'gemini-3-flash-preview',
            'gemini-flash-latest',
        ];
        $prompt = "Kamu adalah asisten konsultan keuangan bisnis UMKM untuk Depot Air Minum Isi Ulang RAJASH di Banda Aceh. Analisis rekap data keuangan dan prediksi operasional berikut dalam format JSON valid dengan tepat 4 field: ringkasan_kondisi (string 2 kalimat Bahasa Indonesia), analisis_arus_kas (string 2 kalimat), peringatan_piutang (string 1-2 kalimat), dan rekomendasi_aksi (array berisi 3 string saran praktis singkat):\n"
            . json_encode($payload, JSON_UNESCAPED_UNICODE);

        $lastStatus = null;
        $deadline = microtime(true) + 18.0; // Jaga total durasi di bawah batas Vercel (30s) & Axios (25s)

        $attemptModels = function (array $candidateModels) use ($apiKey, $prompt, $deadline, &$lastStatus): ?array {
            foreach ($candidateModels as $model) {
                $remaining = $deadline - microtime(true);
                if ($remaining < 2.0) {
                    break;
                }

                $perRequestTimeout = max(3, min(7, (int) floor($remaining)));

                try {
                    $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}";
                    $resp = Http::connectTimeout(3)
                        ->timeout($perRequestTimeout)
                        ->post($endpoint, [
                            'contents' => [
                                ['parts' => [['text' => $prompt]]],
                            ],
                            'generationConfig' => [
                                'temperature' => 0.3,
                                'responseMimeType' => 'application/json',
                            ],
                        ]);

                    if (!$resp->successful()) {
                        $lastStatus = $resp->status();
                        continue;
                    }

                    $text = $resp->json('candidates.0.content.parts.0.text');
                    $cleanText = trim((string) $text);
                    if (preg_match('/```(?:json)?\s*([\s\S]*?)\s*```/i', $cleanText, $matches)) {
                        $cleanText = trim($matches[1]);
                    }

                    $parsed = json_decode($cleanText, true);
                    if (is_array($parsed) && isset($parsed['ringkasan_kondisi'])) {
                        return $parsed;
                    }
                } catch (\Throwable) {
                    $lastStatus = $lastStatus ?? 'timeout';
                }
            }

            return null;
        };

        $result = $attemptModels($models);
        if ($result !== null) {
            return $result;
        }

        // Jika masih terkena gangguan sementara (503/429) dan masih ada sisa waktu, coba ulang cepat model tercepat
        if (in_array($lastStatus, [503, 429], true) && ($deadline - microtime(true)) >= 5.0) {
            usleep(350000);
            $retryResult = $attemptModels(['gemini-flash-lite-latest', 'gemini-3.5-flash-lite']);
            if ($retryResult !== null) {
                return $retryResult;
            }
        }

        $errorNotice = $lastStatus
            ? "Layanan Gemini API sedang mengalami kendala (status {$lastStatus}), menggunakan ringkasan data internal."
            : 'Koneksi ke layanan Gemini API gagal, menggunakan ringkasan data internal.';

        return null;
    }

    private function ensureAiInsightsTable(): bool
    {
        try {
            if (Schema::hasTable('ai_insights')) {
                return true;
            }

            Schema::create('ai_insights', function (Blueprint $table) {
                $table->id();
                $table->string('period_type', 20)->default('monthly');
                $table->string('periode', 120)->index();
                $table->date('reference_date')->nullable()->index();
                $table->string('prediction_engine', 50);
                $table->string('insight_engine', 50);
                $table->string('model_used', 100)->default('Random Forest Regressor');
                $table->decimal('predicted_tomorrow_tx', 8, 2)->nullable();
                $table->decimal('predicted_tomorrow_galon', 8, 2)->nullable();
                $table->json('predictions');
                $table->json('insight');
                $table->json('financial_context')->nullable();
                $table->boolean('is_refresh')->default(false);
                $table->timestamps();
            });

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    private function persistInsightHistory(array $record): array
    {
        if (!$this->ensureAiInsightsTable()) {
            return [
                'saved_id' => null,
                'history_count' => 0,
                'recent_history' => [],
            ];
        }

        try {
            $saved = null;
            if (!$record['is_refresh']) {
                $saved = AiInsight::where('periode', $record['periode'])
                    ->where('reference_date', $record['reference_date'])
                    ->where('prediction_engine', $record['prediction_engine'])
                    ->where('insight_engine', $record['insight_engine'])
                    ->where('created_at', '>=', Carbon::now()->subMinutes(10))
                    ->orderBy('created_at', 'desc')
                    ->first();
            }

            if ($saved === null) {
                $saved = AiInsight::create($record);
            }

            $recentRows = AiInsight::orderBy('created_at', 'desc')
                ->limit(5)
                ->get()
                ->map(fn (AiInsight $row) => $this->serializeHistoryItem($row))
                ->values()
                ->all();

            return [
                'saved_id' => $saved->id,
                'history_count' => AiInsight::count(),
                'recent_history' => $recentRows,
            ];
        } catch (\Throwable) {
            return [
                'saved_id' => null,
                'history_count' => 0,
                'recent_history' => [],
            ];
        }
    }

    private function serializeHistoryItem(AiInsight $row): array
    {
        return [
            'id' => $row->id,
            'period_type' => $row->period_type,
            'periode' => $row->periode,
            'reference_date' => $row->reference_date?->format('Y-m-d'),
            'prediction_engine' => $row->prediction_engine,
            'insight_engine' => $row->insight_engine,
            'predicted_tomorrow_tx' => $row->predicted_tomorrow_tx,
            'predicted_tomorrow_galon' => $row->predicted_tomorrow_galon,
            'ringkasan_kondisi' => $row->insight['ringkasan_kondisi'] ?? null,
            'created_at' => $row->created_at?->toISOString(),
        ];
    }

    private function formatShortDateId(string $ymd): string
    {
        $dt = Carbon::parse($ymd);
        $mon = self::MONTH_SHORT_ID[(int) $dt->month] ?? $dt->format('M');
        return "{$dt->day} {$mon} {$dt->year}";
    }

    private function buildDeterministicInsight(array $payload, ?array $tomorrow): array
    {
        $fmt = fn ($num) => 'Rp' . number_format((float) $num, 0, ',', '.');
        $pemasukan = $fmt($payload['total_pemasukan_rp']);
        $pengeluaran = $fmt($payload['total_pengeluaran_rp']);
        $laba = $fmt($payload['laba_bersih_rp']);
        $piutang = $fmt($payload['total_piutang_aktif_rp']);

        $topExp = $payload['rincian_pengeluaran'][0] ?? null;
        $topExpText = $topExp
            ? "Pos biaya operasional terbesar berasal dari {$topExp['kategori']} ({$fmt($topExp['total_rp'])})."
            : 'Belum terdapat catatan biaya operasional dominan pada periode ini.';

        $topRcv = $payload['daftar_piutang_terbesar'][0] ?? null;
        $topRcvText = $topRcv
            ? "Tagihan terbesar saat ini dari {$topRcv['nama_pelanggan']} ({$fmt($topRcv['nominal_piutang'])})."
            : 'Tidak ada tunggakan piutang besar yang mendesak.';

        $predTx = $tomorrow ? (int) round((float) $tomorrow['prediksi_jumlah_transaksi']) : 0;
        $predGalon = $tomorrow ? (int) round((float) $tomorrow['estimasi_total_galon']) : 0;
        $predMineral = $tomorrow ? (int) round((float) $tomorrow['estimasi_galon_mineral']) : 0;
        $predRo = $tomorrow ? (int) round((float) $tomorrow['estimasi_galon_ro']) : 0;
        $nextDayLabel = $tomorrow ? ($tomorrow['hari_id'] ?? $tomorrow['hari']) : 'berikutnya';

        $statusLaba = $payload['laba_bersih_rp'] >= 0 ? 'surplus' : 'defisit';

        return [
            'ringkasan_kondisi' => "Periode {$payload['periode']} mencatat omzet {$pemasukan} dan biaya {$pengeluaran} dengan selisih bersih {$laba} ({$statusLaba}). Pada hari {$nextDayLabel}, diperkirakan terdapat sekitar {$predTx} transaksi (±{$predGalon} galon).",
            'analisis_arus_kas' => "{$topExpText} Pengendalian biaya rutin tersebut serta kelancaran penagihan pelanggan tempo membantu menjaga saldo kas harian tetap sehat.",
            'peringatan_piutang' => "Total piutang aktif tercatat {$piutang}. {$topRcvText} Disarankan menindaklanjuti pelunasan sebelum pengantaran batch berikutnya.",
            'rekomendasi_aksi' => [
                "Siapkan stok air baku dan galon bersih untuk estimasi ±{$predGalon} galon ({$predMineral} Air Mineral dan {$predRo} Air RO).",
                $topRcv
                    ? "Prioritaskan penagihan piutang {$topRcv['nama_pelanggan']} ({$fmt($topRcv['nominal_piutang'])}) untuk memperkuat kas masuk."
                    : 'Pertahankan disiplin pencatatan transaksi tunai dan tempo agar arus kas harian tetap akurat.',
                $topExp
                    ? "Evaluasi efisiensi biaya {$topExp['kategori']} agar margin keuntungan bersih periode berikutnya tetap optimal."
                    : 'Lanjutkan pencatatan rutin biaya operasional harian di modul Pengeluaran.',
            ],
        ];
    }
}
