<?php

namespace App\Http\Controllers;

use App\Models\Anggota;
use App\Models\DataPemanfaat;
use App\Models\Desa;
use App\Models\JenisaJasa;
use App\Models\JenisProdukPinjaman;
use App\Models\JenisSimpanan;
use App\Models\Kecamatan;
use App\Models\Keluarga;
use App\Models\kode;
use App\Models\PinjamanIndividu;
use App\Models\PinjamanAnggota;
use App\Models\Rekening;
use App\Models\RealAngsuranI;
use App\Models\RealSimpanan;
use App\Models\RencanaAngsuranI;
use App\Models\Simpanan;
use App\Models\SistemAngsuran;
use App\Models\StatusPinjaman;
use App\Models\Transaksi;
use App\Models\User;
use App\Support\Simpanan\ProsesBunga;
use App\Utils\Keuangan;
use App\Utils\Pinjaman;
use App\Utils\Tanggal;
use DNS1D;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use PDF;
use Session;
use Yajra\DataTables\DataTables;

class SimpananController extends Controller
{
    public function index()
    {
        if (request()->ajax()) {
            $lokasi = Session::get('lokasi');
            $tableSimpanan = 'simpanan_anggota_' . $lokasi;
            $tableAnggota  = 'anggota_' . $lokasi;

            $simpanan = DB::table($tableSimpanan . ' as simpanan')
                ->leftJoin($tableAnggota . ' as anggota', 'anggota.id', '=', 'simpanan.nia')
                ->leftJoin('jenis_simpanan as js', 'js.id', '=', 'simpanan.jenis_simpanan')
                ->select(
                    'simpanan.*',
                    'anggota.namadepan as nama_anggota',
                    'js.nama_js as jenis_simpanan_nama'
                )
                ->where('simpanan.status', 'A');

            return DataTables::of($simpanan)
                ->addColumn('nama_anggota', function ($row) {
                    return $row->nama_anggota ?? '-';
                })
                ->addColumn('jenis_simpanan', function ($row) {
                    return $row->jenis_simpanan_nama ?? '-';
                })
                ->addColumn('status', function ($row) {
                    $status = '<span class="badge bg-secondary">-</span>';
                    if ($row->status) {
                        $badge = $row->status == 'A' ? 'success' : 'danger';
                        $status = '<span class="badge bg-' . $badge . '">' . ($row->status == 'A' ? 'Aktif' : 'Non-Aktif') . '</span>';
                    }
                    return $status;
                })
                ->editColumn('jumlah', function ($row) {
                    return 'Rp ' . number_format($row->jumlah, 0, ',', '.');
                })
                ->editColumn('tgl_buka', function ($row) {
                    return date('d/m/Y', strtotime($row->tgl_buka));
                })
                ->orderColumn('id', function ($query, $order) {
                    $query->orderBy('simpanan.id', $order);
                })
                ->orderColumn('nomor_rekening', function ($query, $order) {
                    $query->orderBy('simpanan.nomor_rekening', $order);
                })
                ->orderColumn('nama_anggota', function ($query, $order) {
                    $query->orderBy('anggota.namadepan', $order);
                })
                ->orderColumn('jenis_simpanan', function ($query, $order) {
                    $query->orderBy('js.nama_js', $order);
                })
                ->orderColumn('jumlah', function ($query, $order) {
                    $query->orderBy('simpanan.jumlah', $order);
                })
                ->orderColumn('tgl_buka', function ($query, $order) {
                    $query->orderBy('simpanan.tgl_buka', $order);
                })
                ->orderColumn('status', function ($query, $order) {
                    $query->orderBy('simpanan.status', $order);
                })
                ->filterColumn('nama_anggota', function ($query, $keyword) {
                    $query->where('anggota.namadepan', 'like', "%{$keyword}%");
                })
                ->filterColumn('jenis_simpanan', function ($query, $keyword) {
                    $query->where('js.nama_js', 'like', "%{$keyword}%");
                })
                ->rawColumns(['status'])
                ->make(true);
        }
        $title = 'Daftar Simpanan';
        return view('simpanan.index')->with(compact('title'));
    }

    public function getTransaksi() {
        $bulan = request()->input('bulan');
        $tahun = request()->input('tahun');
        $cif = request()->input('cif');

        $transaksiQuery = Transaksi::where('id_simp', "$cif");

        if ($tahun != 0) {
            $transaksiQuery->whereYear('tgl_transaksi', $tahun);
        }

        if ($bulan != 0) {
            $transaksiQuery->whereMonth('tgl_transaksi', $bulan);
        }

        $transaksi = $transaksiQuery->with('realSimpanan')->orderBy('tgl_transaksi', 'asc')->orderBy('idt', 'asc')->get();

        $transaksi->each(function ($item) {
            $item->ins = User::where('id', $item->id_user)->value('ins');
        });

        $bulankop = $bulan;
        $tahunkop = $tahun;

    $startDate = \Carbon\Carbon::createFromDate(
        $tahunkop,
        $bulankop == 0 ? 1 : $bulankop,
        1
    )->startOfMonth();

    $last_sum = RealSimpanan::where('cif', $cif)
        ->where('tgl_transaksi', '<', $startDate)
        ->orderBy('tgl_transaksi', 'desc')
        ->orderBy('id', 'desc')
        ->value('sum') ?? 0;

    return view('simpanan.partials.detail-transaksi', compact('transaksi', 'bulankop', 'tahunkop', 'cif', 'last_sum'));
}


    public function detailAnggota($id)
    {
        $nia = Simpanan::where('id', $id)->with(['anggota'])->first();
        $title = 'Simpanan $nia->anggota->namadepan';
        return view('simpanan.partials.detail')->with(compact('title', 'nia'));
    }


    public function create()
    {
        $id_angg = request()->get('id_angg');
        $title = 'Registrasi Pinjaman Individu';
        return view('simpanan.create')->with(compact('title', 'id_angg'));
    }

    public function register($id_angg)
    {
        $anggota = Anggota::where('id', $id_angg)->with([
            'Simpanan' => function ($query) {
                $query->orderBy('tgl_buka', 'DESC');
            },
            'pinjaman.sts'
        ])->first();
        $kec = Kecamatan::where('id', Session::get('lokasi'))->first();
        $sistem_angsuran = SistemAngsuran::orderByUsage()->get();
        $js = JenisSimpanan::where(function ($query) {
            $query->where('lokasi', '0')
                ->where('kecuali', 'NOT LIKE', '%#'.session('lokasi').'#%');
        })
        ->orWhere(function ($query) {
            $query->where('lokasi', session('lokasi'))
                ->where('kecuali', 'NOT LIKE', '%#'.session('lokasi').'#%');
        })
        ->orderBy('rek_simp', 'ASC')
        ->get();

        $js_dipilih = $js->first()->id;

        return view('simpanan.partials.register')->with(compact('anggota', 'kec', 'sistem_angsuran', 'js', 'js_dipilih'));
    }

    public function jenis_simpanan($id, Request $request)
    {
        $nia = $request->input('nia');
        $js = JenisSimpanan::where('id',$id)->first();
        $file = $js->file ?? 1;
        $kec = Kecamatan::where('id', Session::get('lokasi'))->first();
        $urutan = Simpanan::where('nia', $nia)->count();
        $anggota = Anggota::where('id', $nia)->first();
        $hubungan = Keluarga::orderBy('kekeluargaan', 'ASC')->get();

        $hubungan_dipilih = 0;

        if ($kec && $anggota) {

            $hubungan_dipilih = $kec->hubungan;
            $kec_id = str_pad($kec->id, 3, '0', STR_PAD_LEFT);
            $anggota_id = str_pad($anggota->id, 3, '0', STR_PAD_LEFT);
            $urutan = 1 + $urutan;
            $urutan_formatted = str_pad($urutan, 2, '0', STR_PAD_LEFT);
            $nomor_rekening = "{$id}-{$kec_id}.{$anggota_id}-{$urutan_formatted}";
        } else {
            $nomor_rekening = 'Data tidak valid';
        }
        $fromkuasa = [
            [
                'id' => '1',
                'nama' => 'Pribadi',
            ],
            [
                'id' => '2',
                'nama' => 'Lembaga',
            ],
        ];
        return response()->json([
            'success' => true,
            'view' => view('simpanan.partials.simpanan', compact('id','file', 'kec', 'anggota', 'nomor_rekening', 'fromkuasa', 'hubungan', 'hubungan_dipilih'))->render()
        ]);
    }

    public function Kuasa($id)
    {
        return response()->json([
            'success' => true,
            'view' => view('simpanan.partials.fromkuasa')->with(compact('id'))->render()
        ]);
    }
    public function show(Simpanan $simpanan)
    {
        $kec = Kecamatan::where('id', Session::get('lokasi'))->first();
        $desa = Desa::where('kd_kec', $kec->kd_kec)->with('sebutan_desa')->get();
        $hubungan = Keluarga::orderBy('kekeluargaan', 'ASC')->get();

        $nia = $simpanan->where('id', $simpanan->id)->with(['anggota', 'js'])->first();
        $title = ucwords($simpanan->anggota->namadepan);
        return view('simpanan.partials.detail')->with(compact('nia', 'title', 'hubungan'));
    }

    public function tutupRekeningKonfirmasi(Simpanan $simpanan)
    {
        $nia = $simpanan->where('id', $simpanan->id)->with(['anggota', 'js'])->first();

        if (!$nia) {
            abort(404);
        }

        if ($nia->status !== 'A') {
            return redirect()->route('simpanan.show', $nia->id)
                ->with('error', 'Rekening ini sudah tidak dalam status Aktif.');
        }

        $jenisSimpanan = JenisSimpanan::where('id', $nia->jenis_simpanan)->first();
        $saldoMinimal = (int) ($jenisSimpanan->saldo_minimal ?? 20000);

        $realTerbaru = RealSimpanan::where('cif', $nia->id)
            ->latest('tgl_transaksi')
            ->latest('lu')
            ->orderBy('id', 'desc')
            ->first();
        $saldoSekarang = $realTerbaru ? (int) $realTerbaru->sum : 0;

        $penarikanNasabah = max(0, $saldoSekarang - $saldoMinimal);
        $biayaPenutupan = $saldoMinimal;

        $title = 'Konfirmasi Tutup Rekening';
        return view('simpanan.tutup_rekening', compact(
            'nia', 'saldoSekarang', 'saldoMinimal', 'penarikanNasabah', 'biayaPenutupan', 'title'
        ));
    }

    public function tutupRekening(Request $request, Simpanan $simpanan)
    {
        $nia = $simpanan->where('id', $simpanan->id)->first();

        if (!$nia) {
            return response()->json(['success' => false, 'message' => 'Rekening tidak ditemukan.'], 404);
        }

        if ($nia->status !== 'A') {
            return response()->json([
                'success' => false,
                'message' => 'Rekening ini tidak berstatus Aktif, tidak dapat ditutup.'
            ], 422);
        }

        if (!$request->has('konfirmasi')) {
            return response()->json([
                'success' => false,
                'message' => 'Konfirmasi penutupan rekening diperlukan.'
            ], 422);
        }

        $jenisSimpanan = JenisSimpanan::where('id', $nia->jenis_simpanan)->first();
        if (!$jenisSimpanan) {
            return response()->json([
                'success' => false,
                'message' => 'Jenis simpanan tidak ditemukan.'
            ], 422);
        }

        $saldoMinimal = (int) ($jenisSimpanan->saldo_minimal ?? 20000);
        $tglSekarang = date('Y-m-d');

        $realTerbaru = RealSimpanan::where('cif', $nia->id)
            ->latest('tgl_transaksi')
            ->latest('lu')
            ->orderBy('id', 'desc')
            ->first();
        $saldoSekarang = $realTerbaru ? (int) $realTerbaru->sum : 0;

        if ($saldoSekarang < $saldoMinimal) {
            return response()->json([
                'success' => false,
                'message' => 'Saldo saat ini (Rp ' . number_format($saldoSekarang, 0, ',', '.') .
                            ') lebih kecil dari saldo minimal (Rp ' . number_format($saldoMinimal, 0, ',', '.') .
                            '). Tarik saldo terlebih dahulu sebelum menutup rekening.'
            ], 422);
        }

        $penarikanNasabah = $saldoSekarang - $saldoMinimal;
        $biayaPenutupan = $saldoMinimal;
        $userId = auth()->user()->id;
        $nomorRekening = $nia->nomor_rekening;
        $namaDebitur = $nia->anggota->namadepan ?? 'Nasabah';

        DB::beginTransaction();
        try {
            if ($penarikanNasabah > 0) {
                Transaksi::create([
                    'tgl_transaksi'    => $tglSekarang,
                    'rekening_debit'   => $jenisSimpanan->rek_simp,
                    'rekening_kredit'  => $jenisSimpanan->rek_kas,
                    'idtp'             => '0',
                    'id_pinj'          => '0',
                    'id_pinj_i'        => '0',
                    'id_simp'          => $nia->id,
                    'keterangan_transaksi' => 'Penutupan Rekening - Penarikan Saldo ' . $nomorRekening,
                    'relasi'           => $namaDebitur,
                    'jumlah'           => $penarikanNasabah,
                    'urutan'           => '0',
                    'id_user'          => $userId,
                ]);

                $idtPenarikan = Transaksi::max('idt');
                RealSimpanan::create([
                    'cif'           => $nia->id,
                    'idt'           => $idtPenarikan,
                    'kode'          => 3,
                    'tgl_transaksi' => $tglSekarang,
                    'real_d'        => $penarikanNasabah,
                    'real_k'        => 0,
                    'sum'           => $saldoMinimal,
                    'lu'            => date('Y-m-d H:i:s'),
                    'id_user'       => $userId,
                ]);
            }

            Transaksi::create([
                'tgl_transaksi'    => $tglSekarang,
                'rekening_debit'   => $jenisSimpanan->rek_simp,
                'rekening_kredit'  => $jenisSimpanan->rek_adm,
                'idtp'             => '0',
                'id_pinj'          => '0',
                'id_pinj_i'        => '0',
                'id_simp'          => $nia->id,
                'keterangan_transaksi' => 'Penutupan Rekening - Biaya Admin Penutupan Buku Rekening ' . $nomorRekening,
                'relasi'           => $namaDebitur,
                'jumlah'           => $biayaPenutupan,
                'urutan'           => '0',
                'id_user'          => $userId,
            ]);

            $idtAdmin = Transaksi::max('idt');
            RealSimpanan::create([
                'cif'           => $nia->id,
                'idt'           => $idtAdmin,
                'kode'          => 8,
                'tgl_transaksi' => $tglSekarang,
                'real_d'        => $biayaPenutupan,
                'real_k'        => 0,
                'sum'           => 0,
                'lu'            => date('Y-m-d H:i:s'),
                'id_user'       => $userId,
            ]);

            Simpanan::where('id', $nia->id)->update([
                'status'    => 'T',
                'tgl_tutup' => $tglSekarang,
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Rekening berhasil ditutup. Saldo sebesar Rp ' .
                            number_format($penarikanNasabah, 0, ',', '.') . ' telah ditarik ke nasabah.',
                'redirect' => '/simpanan'
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Gagal menutup rekening: ' . $e->getMessage()
            ], 500);
        }
    }

    public function indexDitutup()
    {
        if (request()->ajax()) {
            $lokasi = Session::get('lokasi');
            $tableSimpanan = 'simpanan_anggota_' . $lokasi;
            $tableAnggota  = 'anggota_' . $lokasi;

            $simpanan = DB::table($tableSimpanan . ' as simpanan')
                ->leftJoin($tableAnggota . ' as anggota', 'anggota.id', '=', 'simpanan.nia')
                ->leftJoin('jenis_simpanan as js', 'js.id', '=', 'simpanan.jenis_simpanan')
                ->select(
                    'simpanan.*',
                    'anggota.namadepan as nama_anggota',
                    'js.nama_js as jenis_simpanan_nama'
                )
                ->where('simpanan.status', 'T');

            return DataTables::of($simpanan)
                ->addColumn('nama_anggota', function ($row) {
                    return $row->nama_anggota ?? '-';
                })
                ->addColumn('jenis_simpanan', function ($row) {
                    return $row->jenis_simpanan_nama ?? '-';
                })
                ->addColumn('status', function ($row) {
                    return '<span class="badge bg-danger">Ditutup</span>';
                })
                ->editColumn('jumlah', function ($row) {
                    return 'Rp ' . number_format($row->jumlah, 0, ',', '.');
                })
                ->editColumn('tgl_buka', function ($row) {
                    return date('d/m/Y', strtotime($row->tgl_buka));
                })
                ->orderColumn('id', function ($query, $order) {
                    $query->orderBy('simpanan.id', $order);
                })
                ->orderColumn('nomor_rekening', function ($query, $order) {
                    $query->orderBy('simpanan.nomor_rekening', $order);
                })
                ->orderColumn('nama_anggota', function ($query, $order) {
                    $query->orderBy('anggota.namadepan', $order);
                })
                ->orderColumn('jenis_simpanan', function ($query, $order) {
                    $query->orderBy('js.nama_js', $order);
                })
                ->orderColumn('jumlah', function ($query, $order) {
                    $query->orderBy('simpanan.jumlah', $order);
                })
                ->orderColumn('tgl_buka', function ($query, $order) {
                    $query->orderBy('simpanan.tgl_buka', $order);
                })
                ->orderColumn('status', function ($query, $order) {
                    $query->orderBy('simpanan.status', $order);
                })
                ->filterColumn('nama_anggota', function ($query, $keyword) {
                    $query->where('anggota.namadepan', 'like', "%{$keyword}%");
                })
                ->filterColumn('jenis_simpanan', function ($query, $keyword) {
                    $query->where('js.nama_js', 'like', "%{$keyword}%");
                })
                ->rawColumns(['status'])
                ->make(true);
        }
        $title = 'Daftar Simpanan Ditutup';
        return view('simpanan.index_ditutup')->with(compact('title'));
    }


    public function kop(Simpanan $simpanan)
    {
        $simpanan = $simpanan->where('id', $simpanan->id)->with(['anggota', 'js'])->first();
        $title = 'Cetak KOP buku ' . $simpanan->anggota->namadepan;
        return view('simpanan.partials.cetak_kop')->with(compact('title', 'simpanan'));
    }

    public function cetakFormulir(Simpanan $simpanan = null)
    {
        $kec = Kecamatan::where('id', Session::get('lokasi'))->first();
        if ($simpanan && $simpanan->id) {
            $simpanan = $simpanan->with(['anggota', 'js'])->find($simpanan->id);
            $title = 'Formulir Simpanan - ' . ($simpanan->anggota->namadepan ?? 'Nasabah');
        } else {
            $simpanan = null;
            $title = 'Formulir Simpanan Nasabah';
        }

        return view('simpanan.partials.cetak_formulir')->with(compact('title', 'simpanan', 'kec'));
    }

    public function cetakSertifikat(Simpanan $simpanan)
    {
        $kec = Kecamatan::where('id', Session::get('lokasi'))->first();
        $simpanan = $simpanan->where('id', $simpanan->id)->with(['anggota', 'js'])->first();
        $dir = User::where([
            ['lokasi', Session::get('lokasi')],
            ['level', '1'],
            ['jabatan', '1'],
        ])->first();
        $transaksi = Transaksi::where('id_simp', $simpanan->id)->with('realSimpanan', 'user')->orderBy('tgl_transaksi', 'asc')->get();

        $title = 'Cetak Sertifikat' . $simpanan->anggota->namadepan;
        return view('simpanan.partials.cetak_sertifikat', compact('title', 'simpanan', 'kec', 'dir'));

    }

    public function suratKuasaSimpananTabungan(Simpanan $simpanan)
    {
        $simpanan = $simpanan->where('id', $simpanan->id)->with(['anggota', 'anggota.d.sebutan_desa'])->first();

        $kec = Kecamatan::where('id', Session::get('lokasi'))->with('kabupaten')->first();

        $dir = User::where([
            ['level', '1'],
            ['lokasi', Session::get('lokasi')],
        ])
            ->where(function ($query) {
                if (Session::get('lokasi') == '351') {
                    $query->where('jabatan', '3');
                } else {
                    $query->where('jabatan', '1');
                }
            })->with(['j'])->first();

        $kab = $kec->kabupaten;
        if (Keuangan::startWith($kab->nama_kab, 'KOTA') || Keuangan::startWith($kab->nama_kab, 'KAB')) {
            $nama_kabupaten = ucwords(strtolower($kab->nama_kab));
        } else {
            $nama_kabupaten = ' Kabupaten ' . ucwords(strtolower($kab->nama_kab));
        }

        $title = 'Surat Kuasa Simpanan Tabungan (' . $simpanan->anggota->namadepan . ' - CIF. ' . $simpanan->id . ')';

        $pinkel = PinjamanAnggota::where('nia', $simpanan->anggota->id)
            ->whereIn('status', ['W', 'A', 'L'])
            ->orderBy('id', 'desc')
            ->first();

        $viewData = [
            'simpanan' => $simpanan,
            'pinkel' => $pinkel,
            'kec' => $kec,
            'dir' => $dir,
            'nama_kabupaten' => $nama_kabupaten,
            'title' => $title,
            'judul' => $title,
            'type' => 'pdf',
            'report' => 'suratKuasa',
            'logo' => $kec->logo,
            'nama_lembaga' => $kec->nama_lembaga_sort,
            'nama_kecamatan' => $kec->sebutan_kec . ' ' . $kec->nama_kec,
            'nomor_usaha' => '',
            'info' => $kec->alamat_kec . ', Telp.' . $kec->telpon_kec,
        ];

        $html = view('simpanan.partials.surat_kuasa_simpanan_tabungan', $viewData)->render();
        $pdf = PDF::loadHTML($html);

        return $pdf->stream();
    }

    public function koran(Simpanan $simpanan)
    {
        $kec = Kecamatan::where('id', Session::get('lokasi'))->first();
        $simpanan = $simpanan->where('id', $simpanan->id)->with(['anggota', 'js'])->first();
        $transaksi = Transaksi::where('id_simp', $simpanan->id)->with('realSimpanan', 'user')->orderBy('tgl_transaksi', 'asc')->get();
        $title = 'Cetak Rekening Koran' . $simpanan->anggota->namadepan;
        return view('simpanan.partials.cetak_koran')->with(compact('title','transaksi', 'simpanan', 'kec'));
    }

    public function koran_dtl(Simpanan $simpanan, $bln, $thn)
    {
        $kec = Kecamatan::where('id', Session::get('lokasi'))->first();
        $simpanan = $simpanan->where('id', $simpanan->id)->with(['anggota', 'js'])->first();

        $query = Transaksi::where('id_simp', $simpanan->id);

        if ($thn != 0 && $bln != 0) {
            $query->whereYear('tgl_transaksi', $thn)
                  ->whereMonth('tgl_transaksi', $bln);
            $periode = date('F Y', mktime(0, 0, 0, $bln, 1, $thn));
        } elseif ($thn != 0 && $bln == 0) {
            $query->whereYear('tgl_transaksi', $thn);
            $periode = 'Tahun ' . $thn;
        } elseif ($thn == 0) {
            $periode = 'Semua Periode';
        }

        $transaksi = $query->with('realSimpanan', 'user')
                           ->orderBy('tgl_transaksi', 'asc')
                           ->get();

        $title = 'Cetak Rekening Koran ' . $simpanan->anggota->namadepan . ' - ' . $periode;

        return view('simpanan.partials.cetak_koran')->with(compact('title', 'transaksi', 'simpanan', 'kec', 'bln', 'thn'));
    }

    public function cetakKwitansi($idt)
    {
        $transaksi = Transaksi::where('idt', $idt)->first();
        $user = auth()->user();
        $userTransaksi = User::find($transaksi->id_user);

        // Logika untuk menentukan user yang ditampilkan
        $userDisplay = ($user->id == $userTransaksi->id)
            ? $user->ins
            : $user->ins . ' / ' . $userTransaksi->ins;

        $user = $userDisplay;
        // Menentukan kode berdasarkan jenis rekening

        $kode=substr($transaksi->id_simp, 0, 1);

            $title = 'Cetak Pada Kwitansi '.$transaksi->id_simp;

        return view('simpanan.partials.cetak_pada_kwitansi', compact(
            'transaksi',
            'user',
            'title',
            'kode'
        ));
    }

    public function cetakPadaBuku($idt)
    {
        $saldo = 0;
        $transaksi = Transaksi::where('idt', $idt)->whereNull('deleted_at')->with('realSimpanan')->orderBy('tgl_transaksi', 'asc')->first();
        $transaksiCount = Transaksi::where('id_simp', $transaksi->id_simp)
            ->whereNull('deleted_at')
            ->where(function ($query) use ($transaksi) {
                $query->where('tgl_transaksi', '<', $transaksi->tgl_transaksi)
                      ->orWhere(function ($subQuery) use ($transaksi) {
                          $subQuery->where('tgl_transaksi', $transaksi->tgl_transaksi)
                                   ->where('idt', '<=', $transaksi->idt);
                      });
            })
            ->count();

        $user = auth()->user();
        $userTransaksi = User::find($transaksi->id_user);

        // Logika untuk menentukan user yang ditampilkan
        $userDisplay = ($user->id == $userTransaksi->id)
            ? $user->ins
            : $user->ins . ' / ' . $userTransaksi->ins;
        $user = $userDisplay;
        $kode=substr($transaksi->id_simp, 0, 1);
                        if(in_array(substr($transaksi->id_simp, 0, 1), ['1', '2', '5'])) {
                            $debit = 0;
                            $kredit = $transaksi->jumlah;
                            $saldo += $transaksi->jumlah;
                        } elseif(in_array(substr($transaksi->id_simp, 0, 1), ['3', '4', '6', '7'])) {
                            $debit = $transaksi->jumlah;
                            $kredit = 0;
                            $saldo -= $transaksi->jumlah;
                        } else {
                            $debit = 0;
                            $kredit = 0;
                        }

            $title = 'Cetak Pada Buku '.$transaksi->id_simp;
            return view('simpanan.partials.cetak_pada_buku')->with(compact('title','transaksi', 'transaksiCount', 'kode', 'user', 'debit', 'kredit',  'saldo'));
     }

    public function generateSimpanan($cif)
    {
        try {
            // Hapus semua real_simpanan untuk CIF ini
            RealSimpanan::where('cif', $cif)->delete();

            // Ambil semua transaksi simpanan, urutkan sama persis dengan generate_simpanan.php
            $transaksis = Transaksi::where('id_simp', $cif)
                ->whereNull('deleted_at')
                ->orderBy('tgl_transaksi', 'asc')
                ->orderBy('urutan', 'asc')
                ->orderBy('idt', 'asc')
                ->get();

            $sum = 0;
            foreach ($transaksis as $trx) {
                $real_d = 0;
                $real_k = 0;
                $kode   = 0;

                if (
                    str_starts_with($trx->rekening_kredit, '2.1.04.') ||
                    str_starts_with($trx->rekening_kredit, '3.1.01.')
                ) {
                    $real_k = $trx->jumlah;
                    $sum   += $trx->jumlah;

                    if ($trx->rekening_debit === '1.1.01.01') {
                        $kode = ($sum != 0) ? 2 : 1;
                    }
                    if (str_starts_with($trx->rekening_debit, '5.3.04.')) {
                        $kode = 4;
                    }
                } elseif (
                    str_starts_with($trx->rekening_debit, '2.1.04.') ||
                    str_starts_with($trx->rekening_debit, '3.1.01.')
                ) {
                    $real_d = $trx->jumlah;
                    $sum   -= $trx->jumlah;

                    if ($trx->rekening_kredit === '1.1.01.01') {
                        $kode = 3;
                    }
                    if (str_starts_with($trx->rekening_kredit, '4.1.03.')) {
                        $kode = 5;
                    }
                    if ($trx->rekening_kredit === '2.1.03.01') {
                        $kode = 10;
                    }
                }

                RealSimpanan::create([
                    'cif'            => $cif,
                    'idt'            => $trx->idt,
                    'kode'           => $kode,
                    'tgl_transaksi'  => $trx->tgl_transaksi,
                    'real_d'         => $real_d,
                    'real_k'         => $real_k,
                    'sum'            => $sum,
                    'lu'             => now(),
                    'id_user'        => auth()->id(),
                ]);
            }

            return response()->json([
                'success' => true,
                'message' => 'Generate real simpanan berhasil. ' . $transaksis->count() . ' transaksi diproses.'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan: ' . $e->getMessage()
            ], 500);
        }
    }

    public function simpanTransaksi(Request $request)
    {
        $jenisMutasi = $request->jenis_mutasi;
        $tglTransaksi = $request->tgl_transaksi;
        $jumlah = $request->jumlah;
        $nomorRekening = $request->nomor_rekening;
        $lembaga = $request->lembaga;
        $jabatan = $request->jabatan;
        $catatan_simpanan = $request->catatan_simpanan;
        $namaDebitur = $request->nama_debitur;
        $cif = $request->nia;

        $simpanan = Simpanan::where('id', $cif)->first();

        if ($simpanan && $simpanan->status !== 'A') {
            return response()->json([
                'success' => false,
                'message' => 'Rekening ini sudah ditutup dan tidak dapat melakukan transaksi.'
            ], 422);
        }

        if ($simpanan) {
            $parts = explode('/', $tglTransaksi);
            if (count($parts) == 3) {
                $tglTransaksiFormatted = $parts[2] . '-' . $parts[1] . '-' . $parts[0];
            } else {
                $tglTransaksiFormatted = $tglTransaksi;
            }

            if (strtotime($tglTransaksiFormatted) < strtotime($simpanan->tgl_buka)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tanggal transaksi tidak boleh lebih kecil dari tanggal buka simpanan (' .
                                date('d/m/Y', strtotime($simpanan->tgl_buka)) . ')'
                ], 422);
            }
        }


        $jenisSimpanan = JenisSimpanan::where('id', $simpanan->jenis_simpanan)->first();

        $saldoMinimal = (int) ($jenisSimpanan->saldo_minimal ?? 20000);

        $kode = ($jenisMutasi == 1) ? 2 : 3;
        $real = RealSimpanan::where('cif', $cif)->latest('tgl_transaksi')->latest('lu')->orderBy('id', 'desc')->first();
        $jumlahBersih = str_replace(',', '', str_replace('.00', '', $jumlah));

        $sumSebelumnya = $real ? $real->sum : 0;
        $sumBaru = ($jenisMutasi == 1)
            ? $sumSebelumnya + $jumlahBersih
            : $sumSebelumnya - $jumlahBersih;

        if ($jenisMutasi == 2 && $saldoMinimal > 0 && $sumBaru < $saldoMinimal) {
            return response()->json([
                'success' => false,
                'message' => 'Saldo simpanan tidak boleh kurang dari Saldo Minimal (' .
                            number_format($saldoMinimal, 0, ',', '.') . '). ' .
                            'Sisa saldo setelah penarikan: Rp ' . number_format($sumBaru, 0, ',', '.')
            ], 422);
        }

        $transaksi = new Transaksi();
        $transaksi->tgl_transaksi = Tanggal::tglNasional($tglTransaksi);
        $transaksi->rekening_debit = $jenisMutasi == '1' ? $jenisSimpanan->rek_kas : $jenisSimpanan->rek_simp;
        $transaksi->rekening_kredit = $jenisMutasi == '1' ? $jenisSimpanan->rek_simp : $jenisSimpanan->rek_kas;
        $transaksi->idtp = 0;
        $transaksi->id_pinj = 0;
        $transaksi->id_pinj_i = 0;
        $transaksi->id_simp = $cif;
        $transaksi->keterangan_transaksi = $jenisMutasi == '1' ? "Setor Tunai Rekening {$nomorRekening}" : "Tarik Tunai Rekening {$nomorRekening}";
        $transaksi->relasi = $namaDebitur;
        $transaksi->jumlah = str_replace(',', '', str_replace('.00', '', $jumlah));
        $transaksi->urutan = 0;
        $transaksi->id_user = auth()->user()->id;

        if ($transaksi->save()) {
                $maxIdt = Transaksi::max('idt');

                RealSimpanan::create([
                    'cif' => $cif,
                    'idt' => $maxIdt,
                    'kode' => $kode,
                    'tgl_transaksi' => Tanggal::tglNasional($tglTransaksi),
                    'real_d' => ($jenisMutasi == 2) ? $jumlahBersih : 0,
                    'real_k' => ($jenisMutasi == 1) ? $jumlahBersih : 0,
                    'sum' => $sumBaru,
                    'lu' => date('Y-m-d H:i:s'),
                    'id_user' => auth()->user()->id,
                ]);
            return response()->json(['success' => true]);
        } else {
            return response()->json(['success' => false, 'message' => 'Gagal menyimpan transaksi']);
        }

    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'nomor_rekening' => 'required',
            'jenis_simpanan' => 'required',
            'nia' => 'required',
            'setoran_awal' => 'required|numeric',
            'tgl_buka_rekening' => 'required',
            'tgl_minimal_tutup_rekening' => 'required',
            'bunga' => 'required|numeric',
            'pajak_bunga' => 'required|numeric',
            'admin' => 'required|numeric',
            'kuasa' => 'required',
            'ahli_waris' => 'required',
            'hubungan' => 'required',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $simpanan = new Simpanan();
        $simpanan ->nomor_rekening = $request->nomor_rekening;
        $simpanan ->lembaga = $request->lembaga;
        $simpanan ->jabatan = $request->jabatan;
        $simpanan ->catatan_simpanan = $request->catatan_simpanan;
        $simpanan ->jenis_simpanan = $request->jenis_simpanan;
        $simpanan ->nia = $request->nia;
        $simpanan ->jumlah = $request->setoran_awal;
        $simpanan ->tgl_buka = Tanggal::tglNasional($request->tgl_buka_rekening);
        $simpanan ->tgl_tutup = Tanggal::tglNasional($request->tgl_minimal_tutup_rekening);
        $simpanan ->bunga = $request->bunga;
        $simpanan ->pajak = $request->pajak_bunga;
        $simpanan ->admin = $request->admin;
        $simpanan ->status = 'A';
        $simpanan ->sp = $request->kuasa;
        $simpanan ->pengampu = $request->ahli_waris;
        $simpanan ->hubungan = $request->hubungan;
        $simpanan ->user_id = auth()->id();
        $simpanan ->lu = date('Y-m-d H:i:s');
        $simpanan ->save();

        $maxId = Simpanan::max('id');

        $js = JenisSimpanan::where('id', $request->jenis_simpanan)->first();
        $anggota = Anggota::where('id', $request->nia)->first();


        //setoran awal
        Transaksi::create([
            'tgl_transaksi' => Tanggal::tglNasional($request->tgl_buka_rekening),
            'rekening_debit' => $js->rek_kas,
            'rekening_kredit' =>  $js->rek_simp,
            'idtp' => '0',
            'id_pinj' => '0',
            'id_pinj_i' => '0',
            'id_simp' => $maxId,
            'keterangan_transaksi' => 'Setoran Awal ' . $js->nama_js . ' ' . $anggota->namadepan . '',
            'relasi' => $anggota->namadepan . '[' . $request->nia . ']',
            'jumlah' => str_replace(',', '', str_replace('.00', '', $request->setoran_awal)),
            'urutan' => '0',
            'id_user' => auth()->user()->id,
        ]);
        $maxIdt = Transaksi::max('idt');

        //admin register
        $jumlahAdmin = str_replace(',', '', str_replace('.00', '', $request->admin_register));

        if ($jumlahAdmin > 0) {
            Transaksi::create([
                'tgl_transaksi' => Tanggal::tglNasional($request->tgl_buka_rekening),
                'rekening_debit' => $js->rek_kas,
                'rekening_kredit' =>  $js->rek_adm,
                'idtp' => '0',
                'id_pinj' => '0',
                'id_pinj_i' => '0',
                'id_simp' => '0',
                'keterangan_transaksi' => 'Pendapatan Admin Simpanan ' . $js->nama_js . ' ' . $anggota->namadepan . '',
                'relasi' => $anggota->namadepan . '[' . $request->nia . ']',
                'jumlah' => $jumlahAdmin,
                'urutan' => '0',
                'id_user' => auth()->user()->id,
            ]);
        }
        //real setoran awalx
        RealSimpanan::create([
            'cif' => $maxId,
            'idt' => $maxIdt,
            'kode' => 1,
            'tgl_transaksi' => Tanggal::tglNasional($request->tgl_buka_rekening),
            'real_d' =>  '0',
            'real_k' => str_replace(',', '', str_replace('.00', '', $request->setoran_awal)),
            'sum' => str_replace(',', '', str_replace('.00', '', $request->setoran_awal)),
            'lu' => date('Y-m-d H:i:s'),
            'id_user' => auth()->user()->id,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Data simpanan berhasil disimpan',
            'id' => $simpanan->id
        ]);
    }

    public function bunga()
    {
        $id_angg = request()->get('id_angg');
        $title = 'Perhitungan Bunga & Biaya';
        return view('simpanan.bunga')->with(compact('title', 'id_angg'));
    }

    public function infoBunga() {
        $bulan = request()->input('bulan');
        $tahun = request()->input('tahun');

        $tahun_now = $tahun;

        $tahun = $tahun_now;
        $bulan = $bulan - 1;
        if ($bulan == 0) {
            $bulan = 12;
            $tahun--;
        }

        $tahun_lalu = $tahun;
        $bulan_lalu = $bulan - 1;
        if ($bulan_lalu == 0) {
            $bulan_lalu = 12;
            $tahun_lalu--;
        }

        $kec = Kecamatan::where('id', Session::get('lokasi'))->first();
        $jb = $kec->hitung_bunga;
        $tgl_bunga = $kec->tgl_bunga ?? 0;

        $last_day_bulan_lalu = (int) date('t', mktime(0, 0, 0, $bulan_lalu, 1, $tahun_lalu));
        $last_day_bulan_ini  = (int) date('t', mktime(0, 0, 0, $bulan, 1, $tahun));

        if ($tgl_bunga < 0) {
            $day_bunga_lalu = $last_day_bulan_lalu + $tgl_bunga + 1;
            $day_bunga_ini  = $last_day_bulan_ini + $tgl_bunga + 1;

            $day_bunga_lalu = max(1, min($day_bunga_lalu, $last_day_bulan_lalu));
            $day_bunga_ini  = max(1, min($day_bunga_ini, $last_day_bulan_ini));

            $tgl_awal  = sprintf("%04d-%02d-%02d", $tahun_lalu, $bulan_lalu, $day_bunga_lalu);
            $tgl_trans = sprintf("%04d-%02d-%02d", $tahun, $bulan, $day_bunga_ini);
            $tgl_akhir = date("Y-m-d", strtotime($tgl_trans . " -1 day"));
        } else {
            $day_bunga_ini = $tgl_bunga;
            $day_bunga_ini = max(1, min($day_bunga_ini, $last_day_bulan_ini));

            $bulan_depan = $bulan + 1;
            $tahun_depan = $tahun;
            if ($bulan_depan == 13) {
                $bulan_depan = 1;
                $tahun_depan++;
            }

            $last_day_bulan_depan = (int) date('t', mktime(0, 0, 0, $bulan_depan, 1, $tahun_depan));
            $day_bunga_depan = max(1, min($tgl_bunga, $last_day_bulan_depan));

            $tgl_awal  = sprintf("%04d-%02d-%02d", $tahun, $bulan, $day_bunga_ini);
            $tgl_trans = sprintf("%04d-%02d-%02d", $tahun_depan, $bulan_depan, $day_bunga_depan);
            $tgl_akhir = date("Y-m-d", strtotime($tgl_trans . " -1 day"));
        }

        $bulanTahun = \Carbon\Carbon::parse($tgl_trans)->translatedFormat('F Y');
        $datetime_awal  = new \DateTime($tgl_awal);
        $datetime_akhir = new \DateTime($tgl_akhir);
        $selisih = $datetime_awal->diff($datetime_akhir);
        $jumlah_hari = $selisih->days + 1;
        $periodeBelumSelesai = \Carbon\Carbon::parse($tgl_akhir)->gt(\Carbon\Carbon::today());

        // Peringatan: berapa rekening yang sudah punya transaksi bunga pada tanggal
        // proses bulan ini. Digunakan user sebagai informasi sebelum menjalankan.
        $jumlahRekeningAktif = Simpanan::where('status', 'A')->count();

        $jumlahSudahDiproses = 0;
        try {
            $rekeningSudahDiproses = Transaksi::where('tgl_transaksi', Tanggal::tglNasional($tgl_trans))
                ->whereNotNull('id_simp')
                ->where('id_simp', '<>', '0')
                ->whereIn('rekening_debit', [
                    JenisSimpanan::whereNotNull('rek_bunga')->distinct()->pluck('rek_bunga')->toArray(),
                ])
                ->distinct()
                ->pluck('id_simp')
                ->toArray();

            $jumlahSudahDiproses = count($rekeningSudahDiproses);
        } catch (\Throwable $e) {
            $jumlahSudahDiproses = 0;
        }

        return view('simpanan.partials.info_hitung_bunga', compact(
            'jumlah_hari',
            'tgl_awal',
            'tgl_akhir',
            'jb',
            'jumlahSudahDiproses',
            'jumlahRekeningAktif',
            'tgl_trans',
            'bulanTahun',
            'periodeBelumSelesai'
        ));
    }


    /**
     * Cek apakah transaksi jenis tertentu untuk satu rekening & tanggal sudah ada.
     *
     * Kunci idempoten: rekening (id_simp) + tanggal transaksi + akun debit + akun kredit.
     * Diperiksa di dua tempat:
     *   - transaksi_{N}  : sumber transaksi (deleted_at IS NULL, global scope SoftDeletes)
     *   - real_simpanan_{N}: daftar ringkas saldo, dicek lewat relasi ke transaksi
     *                        memakai idt yang menunjuk transaksi tsb.
     *
     * Tidak memakai kode_simpan karena konvensinya berbeda antar writer
     * (proses bunga menulis 5/6/7, generate saldo menulis 0/5/10).
     */
    private function transaksiBungaSudahAda($idSimp, $tglTransaksi, $rekDebit, $rekKredit)
    {
        $adaDiTransaksi = Transaksi::where('tgl_transaksi', $tglTransaksi)
            ->where('rekening_debit', $rekDebit)
            ->where('rekening_kredit', $rekKredit)
            ->where('id_simp', $idSimp)
            ->exists();

        if ($adaDiTransaksi) {
            return true;
        }

        // Cek real_simpanan: cari baris yang menunjuk transaksi bunga/pajak/admin
        // dengan rekening + tanggal yang sama.
        $adaDiReal = RealSimpanan::where('cif', $idSimp)
            ->where('tgl_transaksi', $tglTransaksi)
            ->whereHas('transaksi', function ($q) use ($rekDebit, $rekKredit) {
                $q->where('rekening_debit', $rekDebit)
                  ->where('rekening_kredit', $rekKredit)
                  ->whereNull('deleted_at');
            })
            ->exists();

        return $adaDiReal;
    }

    /**
     * Kunci proses bunga untuk satu lokasi + bulan berjalan.
     *
     * Token pemilik proses dibuat pada request pertama (start=0) dan wajib
     * dibawa di URL batch berikutnya. Token tidak disimpan di session agar
     * tab/window lain pada login yang sama tetap ditolak saat mencoba
     * memulai proses baru.
     */
    private function ambilKunciBunga($tahun, $bulan, $start, $tokenRequest = null)
    {
        $lokasi = Session::get('lokasi');
        $namaKunci = ProsesBunga::namaKunciRun($lokasi, $tahun, $bulan);

        if ((int) $start > 0) {
            $tokenTersimpan = Cache::get($namaKunci);

            if (!ProsesBunga::tokenCocok($tokenRequest, $tokenTersimpan)) {
                return null;
            }

            Cache::put($namaKunci, $tokenTersimpan, ProsesBunga::TTL_KUNCI_RUN);

            return ['nama' => $namaKunci, 'token' => $tokenTersimpan];
        }

        $tokenBaru = bin2hex(random_bytes(16));

        if (!Cache::add($namaKunci, $tokenBaru, ProsesBunga::TTL_KUNCI_RUN)) {
            return null;
        }

        return ['nama' => $namaKunci, 'token' => $tokenBaru];
    }

    public function simpanBunga()
    {
        $tahun = request()->get('tahun');
        $bulan = request()->get('bulan');
        $start = (int) request()->get('start', 0);
        $id = request()->get('id');
        $limit = ProsesBunga::LIMIT_BATCH;

        // -- Kunci proses: satu proses bunga per lokasi + bulan.
        $kunci = $this->ambilKunciBunga($tahun, $bulan, $start, request()->get('run'));

        if ($kunci === null) {
            return response()->view('simpanan.partials.info_proses_bunga', [
                'diproses' => false,
                'pesan'    => 'Proses hitung bunga untuk bulan ini sedang berjalan. '
                           . 'Mohon tunggu sampai proses selesai, lalu coba lagi.',
            ]);
        }

        try {
            $jumlahRekening = $this->hitungRekeningBunga($id);
            $hasil = $this->jalankanProsesBunga(
                $tahun,
                $bulan,
                $start,
                $id,
                $limit,
                $kunci['token'],
                $jumlahRekening
            );

            // Lepas kunci saat batch terakhir selesai.
            if (ProsesBunga::apakahBatchTerakhir($start, $limit, $jumlahRekening)) {
                $this->lepasKunciBunga($kunci);
            }

            return $hasil;
        } catch (\Throwable $e) {
            // Proses gagal: lepaskan kunci agar tidak macet.
            $this->lepasKunciBunga($kunci);
            throw $e;
        }
    }

    /**
     * Lepas kunci proses bunga (hanya jika masih milik pemanggil).
     */
    private function lepasKunciBunga($kunci)
    {
        try {
            if (isset($kunci['nama']) && isset($kunci['token'])
                && Cache::get($kunci['nama']) === $kunci['token']) {
                Cache::forget($kunci['nama']);
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Gagal melepas kunci bunga: ' . $e->getMessage());
        }
    }

    private function hitungRekeningBunga($id)
    {
        if ($id == NULL || $id == "" || $id == 0) {
            return Simpanan::where('status', 'A')->count();
        }

        $id_array = array_filter(array_map('trim', explode(',', (string) $id)), 'is_numeric');

        return Simpanan::whereIn('id', $id_array)->where('status', 'A')->count();
    }

    private function jalankanProsesBunga($tahun, $bulan, $start, $id, $limit, $tokenRun, $count)
    {
        if ($id == NULL || $id == "" || $id == 0) {
            $nia = Simpanan::where('status', 'A')
                           ->orderBy('id', 'asc')
                           ->skip($start)
                           ->take($limit)
                           ->with(['anggota', 'js'])
                           ->get();
        } else {
            $id_array = array_filter(array_map('trim', explode(',', (string) $id)), 'is_numeric');

            $nia = Simpanan::whereIn('id', $id_array)
                           ->where('status', 'A')
                           ->orderBy('id', 'asc')
                           ->skip($start)
                           ->take($limit)
                           ->with(['anggota', 'js'])
                           ->get();
        }

        $tahun_now = $tahun;

        $tahun = $tahun_now;
        $bulan = $bulan - 1;
        if ($bulan == 0) {
            $bulan = 12;
            $tahun--;
        }

        $tahun_lalu = $tahun;
        $bulan_lalu = $bulan - 1;
        if ($bulan_lalu == 0) {
            $bulan_lalu = 12;
            $tahun_lalu--;
        }

        $kec = Kecamatan::where('id', Session::get('lokasi'))->first();
        $tgl_bunga = $kec->tgl_bunga ?? 0;

        $last_day_bulan_lalu = (int) date('t', mktime(0, 0, 0, $bulan_lalu, 1, $tahun_lalu));
        $last_day_bulan_ini  = (int) date('t', mktime(0, 0, 0, $bulan, 1, $tahun));

        if ($tgl_bunga < 0) {
            $day_bunga_lalu = $last_day_bulan_lalu + $tgl_bunga + 1;
            $day_bunga_ini  = $last_day_bulan_ini + $tgl_bunga + 1;

            $day_bunga_lalu = max(1, min($day_bunga_lalu, $last_day_bulan_lalu));
            $day_bunga_ini  = max(1, min($day_bunga_ini, $last_day_bulan_ini));

            $tgl_awal  = sprintf("%04d-%02d-%02d", $tahun_lalu, $bulan_lalu, $day_bunga_lalu);
            $tgl_trans = sprintf("%04d-%02d-%02d", $tahun, $bulan, $day_bunga_ini);
            $tgl_akhir = date("Y-m-d", strtotime($tgl_trans . " -1 day"));
        } else {
            $day_bunga_ini = $tgl_bunga;
            $day_bunga_ini = max(1, min($day_bunga_ini, $last_day_bulan_ini));

            $bulan_depan = $bulan + 1;
            $tahun_depan = $tahun;
            if ($bulan_depan == 13) {
                $bulan_depan = 1;
                $tahun_depan++;
            }

            $last_day_bulan_depan = (int) date('t', mktime(0, 0, 0, $bulan_depan, 1, $tahun_depan));
            $day_bunga_depan = max(1, min($tgl_bunga, $last_day_bulan_depan));

            $tgl_awal  = sprintf("%04d-%02d-%02d", $tahun, $bulan, $day_bunga_ini);
            $tgl_trans = sprintf("%04d-%02d-%02d", $tahun_depan, $bulan_depan, $day_bunga_depan);
            $tgl_akhir = date("Y-m-d", strtotime($tgl_trans . " -1 day"));
        }

        $bulanTahun = \Carbon\Carbon::parse($tgl_trans)->translatedFormat('F Y');

        $datetime_awal  = new \DateTime($tgl_awal);
        $datetime_akhir = new \DateTime($tgl_akhir);
        $selisih = $datetime_awal->diff($datetime_akhir);
        $jumlah_hari = $selisih->days + 1;

        $hitung_bunga = $kec->hitung_bunga;

        // Statistik proses (untuk ditampilkan di popup)
        $jumlahDilewati = 0;   // transaksi yang sudah ada -> dilewati
        $jumlahGagal    = 0;   // rekening yang gagal diproses
        $jumlahDiproses = 0;   // rekening yang diproses (transaksi baru dibuat)

        foreach ($nia as $simp) {
            if (strtotime($tgl_trans) < strtotime($simp->tgl_buka)) {
                continue;
            }

            $saldo_terakhir = RealSimpanan::where('cif', $simp->id)
                ->where('tgl_transaksi', '<', $tgl_awal)
                ->orderByDesc('tgl_transaksi')
                ->orderByDesc('id')
                ->value('sum') ?? 0;

            if ($hitung_bunga == 1) {
                $saldo = RealSimpanan::where('cif', $simp->id)
                    ->where('tgl_transaksi', '<=', $tgl_akhir)
                    ->orderByDesc('tgl_transaksi')
                    ->orderByDesc('id')
                    ->value('sum') ?? 0;

            } elseif ($hitung_bunga == 2) {
                $saldo = RealSimpanan::where('cif', $simp->id)
                    ->whereBetween('tgl_transaksi', [$tgl_awal, $tgl_akhir])
                    ->min('sum') ?? 0;

                $saldo = min($saldo, $saldo_terakhir);
            } else {
                $transaksi = RealSimpanan::where('cif', $simp->id)
                    ->whereBetween('tgl_transaksi', [$tgl_awal, $tgl_akhir])
                    ->orderBy('tgl_transaksi')
                    ->get();

                $jumdeb = 0;
                $jumkre = 0;

                $awal = strtotime($tgl_awal);

                foreach ($transaksi as $real) {
                    $hari_ke = floor(
                        (strtotime($real->tgl_transaksi) - $awal) / 86400
                    ) + 1;

                    $sisa_hari = $jumlah_hari - ($hari_ke - 1);

                    if ($sisa_hari > 0) {
                        $jumdeb += $real->real_d * $sisa_hari;
                        $jumkre += $real->real_k * $sisa_hari;
                    }
                }

                $saldo = $saldo_terakhir
                       + ($jumkre / $jumlah_hari)
                       - ($jumdeb / $jumlah_hari);
            }

            $bunga = 0;
            $pajak = 0;

            $nia_no = $simp->nia;
            if ($simp->sp == 1) {
                $saldo_nia = Simpanan::where('nia', $nia_no)
                    ->where('sp', 1)
                    ->get()
                    ->sum(function ($simpanan) {
                        return RealSimpanan::where('cif', $simpanan->id)
                            ->orderByDesc('tgl_transaksi')
                            ->orderByDesc('id')
                            ->value('sum') ?? 0;
                    });
            } else {
                $saldo_nia = Simpanan::where('id', $simp->id)
                    ->get()
                    ->sum(function ($simpanan) {
                        return RealSimpanan::where('cif', $simpanan->id)
                            ->orderByDesc('tgl_transaksi')
                            ->orderByDesc('id')
                            ->value('sum') ?? 0;
                    });
            }

            if ($kec->min_bunga <= $saldo) {
                $bunga = number_format($saldo * $simp->bunga / 100, 0, '.', '');
            }

            if ($kec->min_pajak <= $saldo_nia) {
                $pajak = number_format($bunga * $simp->pajak / 100, 0, '.', '');
            }

            $admin = $simp->admin;

            $jenisSimpanan = JenisSimpanan::where('id', $simp->jenis_simpanan)->first();
            $tanggal_formatted = Tanggal::tglNasional($tgl_trans);

            // Kunci per akun/periode: membuat cek idempoten + insert atomik
            // walaupun tabel transaksi memakai MyISAM tanpa unique key.
            $kunciAkun = Cache::lock(
                ProsesBunga::namaKunciAkun(Session::get('lokasi'), $simp->id, $tanggal_formatted),
                ProsesBunga::TTL_KUNCI_AKUN
            );
            try {
                $kunciAkun->block(ProsesBunga::WAIT_KUNCI_AKUN);
            } catch (LockTimeoutException $e) {
                \Illuminate\Support\Facades\Log::warning('Kunci akun bunga timeout untuk simpanan '
                    . $simp->id . ' tgl ' . $tanggal_formatted);
                $jumlahGagal++;
                continue;
            }

            try {
                    $realSimpanan = RealSimpanan::where('cif', $simp->id)
                        ->where('tgl_transaksi', '<=', $tgl_trans)
                        ->orderBy('id', 'desc')
                        ->first();

                // -- Kunci idempoten: rekening + tanggal + akun debit + akun kredit.
                //    Dicek di transaksi_{N} DAN real_simpanan_{N} (lihat helper private).
                $bungaExists = $this->transaksiBungaSudahAda(
                    $simp->id,
                    $tanggal_formatted,
                    $jenisSimpanan->rek_bunga,
                    $jenisSimpanan->rek_simp
                );
                $pajakExists = $this->transaksiBungaSudahAda(
                    $simp->id,
                    $tanggal_formatted,
                    $jenisSimpanan->rek_simp,
                    $jenisSimpanan->rek_pajak
                );
                $adminExists = $this->transaksiBungaSudahAda(
                    $simp->id,
                    $tanggal_formatted,
                    $jenisSimpanan->rek_simp,
                    $jenisSimpanan->rek_adm
                );

                if ($bungaExists) {
                    $jumlahDilewati++;
                }
                if ($pajakExists) {
                    $jumlahDilewati++;
                }
                if ($adminExists) {
                    $jumlahDilewati++;
                }

                // -- Semua transaksi untuk satu rekening (bunga+pajak+admin+real_simpanannya)
                //    dibungkus satu DB::transaction agar gagal di tengah tidak menyisakan
                //    data setengah jadi.
                //
                //    Catatan engine: transaksi_{N} memakai MyISAM (tidak bisa rollback),
                //    real_simpanan_{N} memakai InnoDB (bisa rollback). Karena itu:
                //      1) insert ke transaksi_{N} dilakukan SESUDAH seluruh validasi lolos
                //         dan SEBELUM insert real_simpanan;
                //      2) bila insert real_simpanan gagal, transaksi_{N} yang baru dibuat
                //         dihapus (hard delete baris yang baru saja dibuat) agar tidak
                //         menyisakan transaksi tanpa real_simpanan.
                try {
                    DB::transaction(function () use (
                        $simp, $jenisSimpanan, $realSimpanan, $tgl_trans, $tanggal_formatted,
                        $bulanTahun, $bunga, $pajak, $admin,
                        $bungaExists, $pajakExists, $adminExists
                    ) {
                        $transaksiDibuat = [];

                        if (!$bungaExists && $bunga > 0) {
                            $sum_baru = $realSimpanan ? $realSimpanan->sum + $bunga : $bunga;

                            $transaksi = new Transaksi();
                            $transaksi->tgl_transaksi = $tanggal_formatted;
                            $transaksi->rekening_debit = $jenisSimpanan->rek_bunga;
                            $transaksi->rekening_kredit = $jenisSimpanan->rek_simp;
                            $transaksi->idtp = 0;
                            $transaksi->id_pinj = 0;
                            $transaksi->id_pinj_i = 0;
                            $transaksi->id_simp = $simp->id;
                            $transaksi->keterangan_transaksi = "Bunga " . $simp->nomor_rekening . " " . $simp->anggota->namadepan . " bulan " . $bulanTahun;
                            $transaksi->relasi = $simp->anggota->namadepan;
                            $transaksi->jumlah = $bunga;
                            $transaksi->urutan = 0;
                            $transaksi->id_user = auth()->user()->id;

                            if ($transaksi->save()) {
                                $transaksiDibuat[] = $transaksi->idt;
                                try {
                                    RealSimpanan::create([
                                        'cif'           => $simp->id,
                                        // idt memakai id hasil insert transaksi (bukan max(idt)+1 manual)
                                        'idt'           => $transaksi->idt,
                                        'kode'          => 5,
                                        'tgl_transaksi' => $tgl_trans,
                                        'real_d'        => 0,
                                        'real_k'        => $bunga,
                                        'sum'           => $sum_baru,
                                        'lu'            => now(),
                                        'id_user'       => $transaksi->id_user,
                                    ]);
                                } catch (\Throwable $e) {
                                    // Kompensasi: transaksi_{N} (MyISAM) tidak bisa di-rollback,
                                    // jadi hapus baris transaksi yang baru dibuat agar tidak
                                    // menyisakan transaksi tanpa real_simpanan.
                                    Transaksi::where('idt', $transaksi->idt)->forceDelete();

                                    throw $e;
                                }
                            }
                        }

                        if (!$pajakExists && $pajak > 0) {
                            $sum_baru = $realSimpanan ? $realSimpanan->sum - $pajak : $pajak;

                            $transaksi = new Transaksi();
                            $transaksi->tgl_transaksi = $tanggal_formatted;
                            $transaksi->rekening_debit = $jenisSimpanan->rek_simp;
                            $transaksi->rekening_kredit = $jenisSimpanan->rek_pajak;
                            $transaksi->idtp = 0;
                            $transaksi->id_pinj = 0;
                            $transaksi->id_pinj_i = 0;
                            $transaksi->id_simp = $simp->id;
                            $transaksi->keterangan_transaksi = "Pajak Bunga " . $simp->nomor_rekening . " " . $simp->anggota->namadepan . " bulan " . $bulanTahun;
                            $transaksi->relasi = $simp->anggota->namadepan;
                            $transaksi->jumlah = $pajak;
                            $transaksi->urutan = 0;
                            $transaksi->id_user = auth()->user()->id;

                            if ($transaksi->save()) {
                                $transaksiDibuat[] = $transaksi->idt;
                                try {
                                    RealSimpanan::create([
                                        'cif'           => $simp->id,
                                        'idt'           => $transaksi->idt,
                                        'kode'          => 6,
                                        'tgl_transaksi' => $tgl_trans,
                                        'real_d'        => $pajak,
                                        'real_k'        => 0,
                                        'sum'           => $sum_baru,
                                        'lu'            => now(),
                                        'id_user'       => $transaksi->id_user,
                                    ]);
                                } catch (\Throwable $e) {
                                    Transaksi::where('idt', $transaksi->idt)->forceDelete();

                                    throw $e;
                                }
                            }
                        }

                        if (!$adminExists && $admin > 0) {
                            $sum_baru = $realSimpanan ? $realSimpanan->sum - $admin : $admin;

                            $transaksi = new Transaksi();
                            $transaksi->tgl_transaksi = $tanggal_formatted;
                            $transaksi->rekening_debit = $jenisSimpanan->rek_simp;
                            $transaksi->rekening_kredit = $jenisSimpanan->rek_adm;
                            $transaksi->idtp = 0;
                            $transaksi->id_pinj = 0;
                            $transaksi->id_pinj_i = 0;
                            $transaksi->id_simp = $simp->id;
                            $transaksi->keterangan_transaksi = "Admin " . $simp->nomor_rekening . " " . $simp->anggota->namadepan;
                            $transaksi->relasi = $simp->anggota->namadepan;
                            $transaksi->jumlah = $admin;
                            $transaksi->urutan = 0;
                            $transaksi->id_user = auth()->user()->id;

                            if ($transaksi->save()) {
                                $transaksiDibuat[] = $transaksi->idt;
                                try {
                                    RealSimpanan::create([
                                        'cif'           => $simp->id,
                                        'idt'           => $transaksi->idt,
                                        'kode'          => 7,
                                        'tgl_transaksi' => $tgl_trans,
                                        'real_d'        => $admin,
                                        'real_k'        => 0,
                                        'sum'           => $sum_baru,
                                        'lu'            => now(),
                                        'id_user'       => $transaksi->id_user,
                                    ]);
                                } catch (\Throwable $e) {
                                    Transaksi::where('idt', $transaksi->idt)->forceDelete();

                                    throw $e;
                                }
                            }
                        }

                        return $transaksiDibuat;
                    });
                    $jumlahDiproses++;
                } catch (\Throwable $e) {
                    // Catat kegagalan tanpa membatalkan seluruh batch.
                    \Illuminate\Support\Facades\Log::error('Proses bunga gagal untuk simpanan '
                        . $simp->id . ' tgl ' . $tgl_trans . ': ' . $e->getMessage());
                    $jumlahGagal++;
                }
            } finally {
                $kunciAkun->release();
            }
        }

        $link = request()->url('');
        $query = request()->query();

        if (($query['id'] ?? '') == "" || ($query['id'] ?? '') == NULL) {
            $query['id'] = 0;
        }

        $nextStart = $start + $limit;
        $query['start'] = $nextStart;
        $query['run'] = $tokenRun;
        $next = $link . '?' . http_build_query($query);

        if (ProsesBunga::apakahAdaBatchBerikutnya($nextStart, $count)) {
            $persen = ProsesBunga::persentase($nextStart, $count);

            echo '<a href="' . $next . '" id="next"></a>';
            echo '
                <style>
                    @keyframes progress {
                        0% { --percentage: 0; }
                        100% { --percentage: var(--value); }
                    }

                    @property --percentage {
                        syntax: "<number>";
                        inherits: true;
                        initial-value: 0;
                    }

                    [role="progressbar"] {
                        --percentage: var(--value);
                        --primary: #369;
                        --secondary: #adf;
                        --size: 200px;
                        animation: progress 1s 0.2s forwards;
                        width: var(--size);
                        aspect-ratio: 1;
                        border-radius: 50%;
                        position: relative;
                        overflow: hidden;
                        display: grid;
                        place-items: center;
                        margin: 100px auto;
                    }

                    [role="progressbar"]::before {
                        content: "";
                        position: absolute;
                        top: 0;
                        left: 0;
                        width: 100%;
                        height: 100%;
                        background: conic-gradient(var(--primary) calc(var(--percentage) * 1%), var(--secondary) 0);
                        mask: radial-gradient(white 55%, transparent 0);
                        mask-mode: alpha;
                        -webkit-mask: radial-gradient(#0000 55%, #000 0);
                        -webkit-mask-mode: alpha;
                    }

                    [role="progressbar"]::after {
                        counter-reset: percentage var(--value);
                        content: counter(percentage) "%";
                        font-family: Helvetica, Arial, sans-serif;
                        font-size: calc(var(--size) / 5);
                        color: var(--primary);
                    }
                </style>

                <div role="progressbar" aria-valuenow="' . $persen . '" aria-valuemin="0" aria-valuemax="100" style="--value: ' . $persen . '"></div>

                <div style="text-align:center; margin-top: 12px; font-size: 14px; color: #555;">
                    Rekening diproses: <strong>' . $jumlahDiproses . '</strong>
                    &nbsp;|&nbsp; Dilewati (sudah diproses): <strong>' . $jumlahDilewati . '</strong>
                    &nbsp;|&nbsp; Gagal: <strong>' . $jumlahGagal . '</strong>
                </div>

                <script>document.querySelector("#next").click()</script>
            ';
            // PENTING: gunakan return (bukan exit) supaya simpanBunga()
            // tetap melepas kunci proses.
            return;
        } else {
            echo '<div style="text-align:center; margin-top: 30px; font-size: 15px; color: #333;">
                <div style="font-size: 40px; color: #28a745;">&#10004;</div>
                <strong>Proses hitung bunga selesai.</strong><br>
                Rekening diproses: <strong>' . $jumlahDiproses . '</strong><br>
                Dilewati (sudah diproses sebelumnya): <strong>' . $jumlahDilewati . '</strong><br>
                Gagal: <strong>' . $jumlahGagal . '</strong>
            </div>';
            echo '<script>
                if (window.opener) { window.opener.postMessage("closed", "*"); }
                setTimeout(function(){ window.close(); }, 2500);
            </script>';
            // PENTING: gunakan return (bukan exit) supaya simpanBunga()
            // tetap melepas kunci proses.
            return;
        }
    }

    /**
     * CATATAN: method ini MATI (tidak dirouting di routes/web.php) dan tidak
     * boleh dipakai ulang.
     *
     * Alasan:
     *   - memakai variabel yang tidak terdefinisi ($jenisMutasi, $jumlah,
     *     $jumlahBersih) sehingga akan error bila dipanggil;
     *   - tidak punya idempoten, tanpa DB::transaction, tanpa lock;
     *   - menulis kode_simpan 2/3 (setor/tarik), bukan bunga.
     *
     * Proses hitung bunga yang benar ada di simpanBunga() dan infoBunga().
     */
    public function simpanTransaksiBunga(Request $request)
    {
        $tglTransaksi = now();
        $cifInput = $request->cif; // Bisa kosong atau berisi daftar CIF (misal: "2,3,12,34")
        $kec = Kecamatan::where('id', Session::get('lokasi'))->first();

        if (empty($cifInput)) {
            $simpananList = Simpanan::where('status', 'A')
                                    ->with('anggota')
                                    ->get();
        } else {
            $cifArray = explode(',', $cifInput);
            $simpananList = Simpanan::where('status', 'A')
                                    ->whereIn('id', $cifArray)
                                    ->with('anggota')
                                    ->get();
        }
        foreach ($simpananList as $simpanan) {

            $cif = $simpanan->id;
            $nomorRekening = $simpanan->no_rekening;
            $namaDebitur = $simpanan->anggota->namadepan;
            $simpanan = Simpanan::where('id', $cif)->first();

            // Validasi: Skip jika tanggal transaksi kurang dari tanggal buka simpanan
            if (strtotime(date('Y-m-d', strtotime($tglTransaksi))) < strtotime($simpanan->tgl_buka)) {
                continue; // Skip simpanan ini
            }

            $jenisSimpanan = JenisSimpanan::where('id', $simpanan->jenis_simpanan)->first();


            $real = RealSimpanan::where('cif', $cif)->latest('tgl_transaksi')->first();
            $sumSebelumnya = $real ? $real->sum : 0;
            if($sumSebelumnya>=$kec->min_bunga){

            }
            $bunga = 10000;
            $pajak = 10000;
            $admin = 10000;

            $transaksi = new Transaksi();
            $transaksi->tgl_transaksi = Tanggal::tglNasional($tglTransaksi);
            $transaksi->rekening_debit = ($jenisMutasi == '1') ? $jenisSimpanan->rek_kas : $jenisSimpanan->rek_simp;
            $transaksi->rekening_kredit = ($jenisMutasi == '1') ? $jenisSimpanan->rek_simp : $jenisSimpanan->rek_kas;
            $transaksi->idtp = 0;
            $transaksi->id_pinj = 0;
            $transaksi->id_pinj_i = 0;
            $transaksi->id_simp = $cif;
            $transaksi->keterangan_transaksi = ($jenisMutasi == '1') ? "Setor Tunai Rekening {$nomorRekening}" : "Tarik Tunai Rekening {$nomorRekening}";
            $transaksi->relasi = $namaDebitur;
            $transaksi->jumlah = str_replace(',', '', str_replace('.00', '', $jumlah));
            $transaksi->urutan = 0;
            $transaksi->id_user = auth()->user()->id;

            $maxIdt = Transaksi::where('id_simp', $cif)->max('idt');
            $sumBaru = ($jenisMutasi == 1)
                ? $sumSebelumnya + $jumlahBersih
                : $sumSebelumnya - $jumlahBersih;

                $jm = ($jenisMutasi == 1) ? 2 : 3;
            $kode   = kode::where('def', $jm);

            RealSimpanan::create([
                'cif' => $cif,
                'idt' => $maxIdt,
                'kode' => ($jenisMutasi == 1) ? 2 : 3,
                'tgl_transaksi' => Tanggal::tglNasional($tglTransaksi),
                'real_d' => ($jenisMutasi == 2) ? $jumlahBersih : 0,
                'real_k' => ($jenisMutasi == 1) ? $jumlahBersih : 0,
                'sum' => $sumBaru,
                'lu' => now(),
                'id_user' => auth()->user()->id,
            ]);

            $transaksi->save();
        }

        return response()->json(['success' => true, 'message' => 'Transaksi berhasil disimpan']);
    }



}
