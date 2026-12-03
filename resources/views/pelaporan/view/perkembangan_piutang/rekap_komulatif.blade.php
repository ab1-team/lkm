@php
    $format = function ($value) {
        return number_format((float) $value);
    };
    $persen = function ($value) {
        return number_format(floor((float) $value * 100));
    };
@endphp

@extends('pelaporan.layout.base')

@section('content')
    <style>
        html {
            margin-left: 40px;
            margin-right: 40px;
        }
    </style>

    <table border="0" width="100%" align="center" cellpadding="0" style="font-size: 11px;">
        <tr>
            <td colspan="3" align="center">
                <div style="font-size: 18px;">
                    <b>DAFTAR PERKEMBANGAN PIUTANG REKAP KOMULATIF</b>
                </div>
                <div style="font-size: 16px;">
                    <b>{{ strtoupper($sub_judul) }}</b>
                </div>
            </td>
        </tr>
        <tr>
            <td colspan="3" height="5"></td>
        </tr>
    </table>

    <table border="0" width="100%" cellspacing="0" cellpadding="0" style="font-size: 8px; table-layout: fixed;">
        <tr style="background: rgb(230, 230, 230); font-weight: bold;">
            <th class="t l b" rowspan="2" width="2%">No</th>
            <th class="t l b" rowspan="2" width="12%">Jenis Produk Piutang</th>
            <th class="t l b" rowspan="2" width="4%">Total Pinjaman</th>
            <th class="t l b" rowspan="2" width="6%">Alokasi</th>
            <th class="t l b" colspan="2" width="12%">Target</th>
            <th class="t l b" colspan="2" width="12%">Real s.d. Bulan Lalu</th>
            <th class="t l b" colspan="2" width="12%">Real Bulan Ini</th>
            <th class="t l b" colspan="2" width="12%">Real s.d. Bulan Ini</th>
            <th class="t l b" rowspan="2" width="7%">Saldo</th>
            <th class="t l b" rowspan="2" width="3%">%</th>
            <th class="t l b r" colspan="2" width="12%">Tunggakan</th>
        </tr>
        <tr style="background: rgb(230, 230, 230); font-weight: bold;">
            <th class="t l b" width="6%">Pokok</th>
            <th class="t l b" width="6%">Jasa</th>
            <th class="t l b" width="6%">Pokok</th>
            <th class="t l b" width="6%">Jasa</th>
            <th class="t l b" width="6%">Pokok</th>
            <th class="t l b" width="6%">Jasa</th>
            <th class="t l b" width="6%">Pokok</th>
            <th class="t l b" width="6%">Jasa</th>
            <th class="t l b" width="6%">Pokok</th>
            <th class="t l b r" width="6%">Jasa</th>
        </tr>

        @if (count($rows_individu) > 0)
            <tr style="font-weight: bold;">
                <td class="t l b r" colspan="16" align="left">A. PINJAMAN INDIVIDU</td>
            </tr>
            @foreach ($rows_individu as $index => $row)
                <tr>
                    <td class="t l b" align="center">{{ $index + 1 }}</td>
                    <td class="t l b" align="left">{{ $row['nama'] }}</td>
                    <td class="t l b" align="center">{{ $format($row['total_pinjaman']) }}</td>
                    <td class="t l b" align="right">{{ $format($row['alokasi']) }}</td>
                    <td class="t l b" align="right">{{ $format($row['target_pokok']) }}</td>
                    <td class="t l b" align="right">{{ $format($row['target_jasa']) }}</td>
                    <td class="t l b" align="right">{{ $format($row['real_bl_pokok']) }}</td>
                    <td class="t l b" align="right">{{ $format($row['real_bl_jasa']) }}</td>
                    <td class="t l b" align="right">{{ $format($row['real_bi_pokok']) }}</td>
                    <td class="t l b" align="right">{{ $format($row['real_bi_jasa']) }}</td>
                    <td class="t l b" align="right">{{ $format($row['real_pokok']) }}</td>
                    <td class="t l b" align="right">{{ $format($row['real_jasa']) }}</td>
                    <td class="t l b" align="right">{{ $format($row['saldo']) }}</td>
                    <td class="t l b" align="center">{{ $persen($row['pross']) }}</td>
                    <td class="t l b" align="right">{{ $format($row['tunggakan_pokok']) }}</td>
                    <td class="t l b r" align="right">{{ $format($row['tunggakan_jasa']) }}</td>
                </tr>
            @endforeach
            <tr style="font-weight: bold;">
                <td class="t l b r" colspan="2" align="left">Jumlah Pinjaman Individu</td>
                <td class="t l b" align="center">{{ $format($total_individu['total_pinjaman']) }}</td>
                <td class="t l b" align="right">{{ $format($total_individu['alokasi']) }}</td>
                <td class="t l b" align="right">{{ $format($total_individu['target_pokok']) }}</td>
                <td class="t l b" align="right">{{ $format($total_individu['target_jasa']) }}</td>
                <td class="t l b" align="right">{{ $format($total_individu['real_bl_pokok']) }}</td>
                <td class="t l b" align="right">{{ $format($total_individu['real_bl_jasa']) }}</td>
                <td class="t l b" align="right">{{ $format($total_individu['real_bi_pokok']) }}</td>
                <td class="t l b" align="right">{{ $format($total_individu['real_bi_jasa']) }}</td>
                <td class="t l b" align="right">{{ $format($total_individu['real_pokok']) }}</td>
                <td class="t l b" align="right">{{ $format($total_individu['real_jasa']) }}</td>
                <td class="t l b" align="right">{{ $format($total_individu['saldo']) }}</td>
                <td class="t l b" align="center">{{ $persen($total_individu['pross']) }}</td>
                <td class="t l b" align="right">{{ $format($total_individu['tunggakan_pokok']) }}</td>
                <td class="t l b r" align="right">{{ $format($total_individu['tunggakan_jasa']) }}</td>
            </tr>
        @endif

        @if (count($rows_kelompok) > 0)
            <tr style="font-weight: bold;">
                <td class="t l b r" colspan="16" align="left">B. PINJAMAN KELOMPOK</td>
            </tr>
            @foreach ($rows_kelompok as $index => $row)
                <tr>
                    <td class="t l b" align="center">{{ $index + 1 }}</td>
                    <td class="t l b" align="left">{{ $row['nama'] }}</td>
                    <td class="t l b" align="center">{{ $format($row['total_pinjaman']) }}</td>
                    <td class="t l b" align="right">{{ $format($row['alokasi']) }}</td>
                    <td class="t l b" align="right">{{ $format($row['target_pokok']) }}</td>
                    <td class="t l b" align="right">{{ $format($row['target_jasa']) }}</td>
                    <td class="t l b" align="right">{{ $format($row['real_bl_pokok']) }}</td>
                    <td class="t l b" align="right">{{ $format($row['real_bl_jasa']) }}</td>
                    <td class="t l b" align="right">{{ $format($row['real_bi_pokok']) }}</td>
                    <td class="t l b" align="right">{{ $format($row['real_bi_jasa']) }}</td>
                    <td class="t l b" align="right">{{ $format($row['real_pokok']) }}</td>
                    <td class="t l b" align="right">{{ $format($row['real_jasa']) }}</td>
                    <td class="t l b" align="right">{{ $format($row['saldo']) }}</td>
                    <td class="t l b" align="center">{{ $persen($row['pross']) }}</td>
                    <td class="t l b" align="right">{{ $format($row['tunggakan_pokok']) }}</td>
                    <td class="t l b r" align="right">{{ $format($row['tunggakan_jasa']) }}</td>
                </tr>
            @endforeach
            <tr style="font-weight: bold;">
                <td class="t l b r" colspan="2" align="left">Jumlah Pinjaman Kelompok</td>
                <td class="t l b" align="center">{{ $format($total_kelompok['total_pinjaman']) }}</td>
                <td class="t l b" align="right">{{ $format($total_kelompok['alokasi']) }}</td>
                <td class="t l b" align="right">{{ $format($total_kelompok['target_pokok']) }}</td>
                <td class="t l b" align="right">{{ $format($total_kelompok['target_jasa']) }}</td>
                <td class="t l b" align="right">{{ $format($total_kelompok['real_bl_pokok']) }}</td>
                <td class="t l b" align="right">{{ $format($total_kelompok['real_bl_jasa']) }}</td>
                <td class="t l b" align="right">{{ $format($total_kelompok['real_bi_pokok']) }}</td>
                <td class="t l b" align="right">{{ $format($total_kelompok['real_bi_jasa']) }}</td>
                <td class="t l b" align="right">{{ $format($total_kelompok['real_pokok']) }}</td>
                <td class="t l b" align="right">{{ $format($total_kelompok['real_jasa']) }}</td>
                <td class="t l b" align="right">{{ $format($total_kelompok['saldo']) }}</td>
                <td class="t l b" align="center">{{ $persen($total_kelompok['pross']) }}</td>
                <td class="t l b" align="right">{{ $format($total_kelompok['tunggakan_pokok']) }}</td>
                <td class="t l b r" align="right">{{ $format($total_kelompok['tunggakan_jasa']) }}</td>
            </tr>
        @endif

        <tr style="font-weight: bold;">
            <td class="t l b r" colspan="2" align="left">TOTAL</td>
            <td class="t l b" align="center">{{ $format($total_rekap['total_pinjaman']) }}</td>
            <td class="t l b" align="right">{{ $format($total_rekap['alokasi']) }}</td>
            <td class="t l b" align="right">{{ $format($total_rekap['target_pokok']) }}</td>
            <td class="t l b" align="right">{{ $format($total_rekap['target_jasa']) }}</td>
            <td class="t l b" align="right">{{ $format($total_rekap['real_bl_pokok']) }}</td>
            <td class="t l b" align="right">{{ $format($total_rekap['real_bl_jasa']) }}</td>
            <td class="t l b" align="right">{{ $format($total_rekap['real_bi_pokok']) }}</td>
            <td class="t l b" align="right">{{ $format($total_rekap['real_bi_jasa']) }}</td>
            <td class="t l b" align="right">{{ $format($total_rekap['real_pokok']) }}</td>
            <td class="t l b" align="right">{{ $format($total_rekap['real_jasa']) }}</td>
            <td class="t l b" align="right">{{ $format($total_rekap['saldo']) }}</td>
            <td class="t l b" align="center">{{ $persen($total_rekap['pross']) }}</td>
            <td class="t l b" align="right">{{ $format($total_rekap['tunggakan_pokok']) }}</td>
            <td class="t l b r" align="right">{{ $format($total_rekap['tunggakan_jasa']) }}</td>
        </tr>

        <tr>
            <td colspan="16">
                <div style="margin-top: 16px;"></div>
                {!! json_decode(str_replace('{tanggal}', $tanggal_kondisi, $kec->ttd->tanda_tangan_pelaporan), true) !!}
            </td>
        </tr>
    </table>
@endsection
