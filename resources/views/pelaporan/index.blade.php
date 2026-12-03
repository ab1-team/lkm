@php
    $thn_awal = explode('-', $kec->tgl_pakai)[0];
@endphp

@extends('layouts.base')

@section('style')
    <style>
        .btn-action-card {
            transition: all 0.3s cubic-bezier(0.25, 0.8, 0.25, 1) !important;
        }

        .btn-action-card:hover {
            transform: translateY(-5px) !important;
            box-shadow: 0 1rem 2.5rem rgba(0, 0, 0, .15) !important;
        }

        .card-pelaporan-icon-shape {
            width: 56px;
            height: 56px;
            background-position: 50%;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
        }
    </style>
@endsection

@section('content')
    <div class="app-main__inner">

        <div class="main-card mb-3 card">
            <div class="card-body">
                <form action="/pelaporan/preview"class="needs-validation" novalidate method="post" id="FormPelaporan"
                    target="_blank">
                    @csrf

                    <br>
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label for="validationCustom01" class="form-label">Tahunan</label>
                            <select class=" pelaporanselect2 form-control" name="tahun" id="tahun">
                                <option value="">---</option>
                                @for ($i = date('Y'); $i >= $thn_awal; $i--)
                                    <option {{ $i == date('Y') ? 'selected' : '' }} value="{{ $i }}">
                                        {{ $i }}
                                    </option>
                                @endfor
                            </select>
                            <small class="text-danger" id="msg_tahun"></small>
                            <div class="valid-feedback">
                                success!!
                            </div>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label for="validationCustom02" class="form-label">Bulanan</label>
                            <select class="pelaporanselect2 form-control" name="bulan" id="bulan">
                                <option value="">---</option>
                                <option {{ date('m') == '01' ? 'selected' : '' }} value="01">01. JANUARI</option>
                                <option {{ date('m') == '02' ? 'selected' : '' }} value="02">02. FEBRUARI</option>
                                <option {{ date('m') == '03' ? 'selected' : '' }} value="03">03. MARET</option>
                                <option {{ date('m') == '04' ? 'selected' : '' }} value="04">04. APRIL</option>
                                <option {{ date('m') == '05' ? 'selected' : '' }} value="05">05. MEI</option>
                                <option {{ date('m') == '06' ? 'selected' : '' }} value="06">06. JUNI</option>
                                <option {{ date('m') == '07' ? 'selected' : '' }} value="07">07. JULI</option>
                                <option {{ date('m') == '08' ? 'selected' : '' }} value="08">08. AGUSTUS</option>
                                <option {{ date('m') == '09' ? 'selected' : '' }} value="09">09. SEPTEMBER</option>
                                <option {{ date('m') == '10' ? 'selected' : '' }} value="10">10. OKTOBER</option>
                                <option {{ date('m') == '11' ? 'selected' : '' }} value="11">11. NOVEMBER</option>
                                <option {{ date('m') == '12' ? 'selected' : '' }} value="12">12. DESEMBER</option>
                            </select>
                            <small class="text-danger" id="msg_bulan"></small>
                            <div class="valid-feedback">
                                success!!
                            </div>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label for="hari" class="form-label">Harian</label>
                            <select class="pelaporanselect2 form-control" name="hari" id="hari">
                                <option value="">---</option>
                                @for ($j = 1; $j <= 31; $j++)
                                    @if ($j < 10)
                                        <option value="0{{ $j }}">0{{ $j }}</option>
                                    @else
                                        <option value="{{ $j }}">{{ $j }}</option>
                                    @endif
                                @endfor
                            </select>
                            <small class="text-danger" id="msg_hari"></small>
                            <div class="valid-feedback">
                                success!!
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div id="namaLaporan" class="col-md-6">
                            <div class="my-2">
                                <label class="form-label" for="laporan">Nama Laporan</label>
                                <select class="pelaporanselect2 form-control" name="laporan" id="laporan">
                                    <option value="">---</option>
                                    @foreach ($laporan as $lap)
                                        <option value="{{ $lap->file }}">
                                            {{ str_pad($loop->iteration, 2, '0', STR_PAD_LEFT) }}.
                                            {{ $lap->nama_laporan }}
                                        </option>
                                    @endforeach
                                </select>
                                <small class="text-danger" id="msg_laporan"></small>
                            </div>
                        </div>
                        <div id="subLaporan" class="col-md-6">
                            <div class="my-2">
                                <label class="form-label" for="sub_laporan">Nama Sub Laporan</label>
                                <select class="pelaporanselect2 form-control" name="sub_laporan" id="sub_laporan">
                                    <option value="">---</option>
                                </select>
                                <small class="text-danger" id="msg_sub_laporan"></small>
                            </div>
                        </div>
                    </div>
                    <input type="hidden" name="type" id="type" value="preview">

                    <div class="d-flex justify-content-end mt-3">
                        <button type="button" id="GenerateSaldo" class="btn btn-sm btn-danger me-2">Simpan Saldo</button>
                        <button type="button" id="SimpanSaldo" class="btn btn-sm btn-danger me-2 d-none">Simpan Saldo</button>
                        <button type="button" id="Excel" class="btn btn-sm btn-success me-2">Excel</button>
                        <button type="button" id="Preview" class="btn btn-sm btn-dark me-2">Web View</button>
                        <button type="button" id="Pdf" class="btn btn-sm btn-outline-dark">Preview</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="row mt-2 mb-3">
            <div class="col-lg-4 col-md-6 mb-3">
                <div class="card overflow-hidden border-0 shadow h-10" style="border-radius: 8px;">
                    <div class="card-body p-3 d-flex flex-column align-items-center text-center justify-content-center">
                        <div
                            class="card-pelaporan-icon-shape bg-gradient-danger shadow-danger text-center rounded-circle mb-2 d-flex align-items-center justify-content-center">
                            <i class="fas fa-save text-white" style="font-size: 1.3rem;"></i>
                        </div>
                        <h5 class="font-weight-bolder text-dark mb-1" style="font-size: 1rem;">Simpan Saldo</h5>
                        <p class="text-xs text-secondary px-2 mb-0">Sinkronisasi transaksi buku besar, jika saldo buku besar tidak sama dengan di CaLK/Laba Rugi.</p>
                    </div>
                </div>
            </div>
            <div class="col-lg-4 col-md-6 mb-3">
                <div class="card overflow-hidden border-0 shadow h-10" style="border-radius: 8px;">
                    <div class="card-body p-3 d-flex flex-column align-items-center text-center justify-content-center">
                        <div
                            class="card-pelaporan-icon-shape bg-gradient-success shadow-success text-center rounded-circle mb-2 d-flex align-items-center justify-content-center">
                            <i class="fas fa-file-excel text-white" style="font-size: 1.3rem;"></i>
                        </div>
                        <h5 class="font-weight-bolder text-dark mb-1" style="font-size: 1rem;">Export Excel</h5>
                        <p class="text-xs text-secondary px-2 mb-0">Mengunduh berkas laporan dalam format Microsoft Excel
                            (.xlsx).</p>
                    </div>
                </div>
            </div>
            <div class="col-lg-4 col-md-12 mb-3">
                <div class="card overflow-hidden border-0 shadow h-10" style="border-radius: 8px;">
                    <div class="card-body p-3 d-flex flex-column align-items-center text-center justify-content-center">
                        <div
                            class="card-pelaporan-icon-shape bg-gradient-dark shadow-dark text-center rounded-circle mb-2 d-flex align-items-center justify-content-center">
                            <i class="fas fa-file-pdf text-white" style="font-size: 1.3rem;"></i>
                        </div>
                        <h5 class="font-weight-bolder text-dark mb-1" style="font-size: 1rem;">Preview Laporan</h5>
                        <p class="text-xs text-secondary px-2 mb-0">Melihat pratinjau laporan di browser. Gunakan Ctrl+P
                            untuk menyimpan sebagai PDF.</p>
                    </div>
                </div>
            </div>
        </div>

        <div id="LayoutPreview" style="display:none;">
            <div class="p-2"></div>
        </div>
    </div>
@endsection

@section('script')
    <script>
        //select 2
        $(document).ready(function() {
            $('.pelaporanselect2').select2({
                theme: 'bootstrap4',
                width: '100%'
            });
        });



        $(document).on('change', '#tahun, #bulan', function(e) {
            e.preventDefault()

            var file = $('select#laporan').val()
            subLaporan(file)
        })

        $(document).on('change', '#laporan', function(e) {
            e.preventDefault()

            var file = $(this).val()
            subLaporan(file)
        })

        function subLaporan(file) {
            var tahun = $('select#tahun').val()
            var bulan = $('select#bulan').val()

            if (file == 'calk') {
                $('#namaLaporan').removeClass('col-md-6')
                $('#namaLaporan').addClass('col-md-12')
                $('#subLaporan').removeClass('col-md-6')
                $('#subLaporan').addClass('col-md-12')
            }

            $.get('/pelaporan/sub_laporan/' + file + '?tahun=' + tahun + '&bulan=' + bulan, function(result) {
                $('#subLaporan').html(result)
            })
        }

        $(document).on('click', '#Preview', async function(e) {
            e.preventDefault()

            $(this).closest('form').find('#type').val('preview') // FIX: parent() → closest()
            var file = $('select#laporan').val()
            if (file == 'calk') {
                await $('textarea#sub_laporan').val(quill.container.firstChild.innerHTML)
            }

            var form = $('#FormPelaporan')
            if (file != '') {
                form.submit()
            }
        })

        $(document).on('click', '#Pdf', async function(e) {
            e.preventDefault()

            $(this).closest('form').find('#type').val('pdf')
            var file = $('select#laporan').val()
            if (file == 'calk') {
                await $('textarea#sub_laporan').val(quill.container.firstChild.innerHTML)
            }

            var form = $('#FormPelaporan')
            if (file != '') {
                form.submit()
            }
        })

        $(document).on('click', '#Excel', async function(e) {
            e.preventDefault()

            $(this).closest('form').find('#type').val('excel') // FIX: parent() → closest()
            var file = $('select#laporan').val()
            if (file == 'calk') {
                await $('textarea#sub_laporan').val(quill.container.firstChild.innerHTML)
            }

            var form = $('#FormPelaporan')
            console.log(form.serialize())
            if (file != '') {
                form.submit()
            }
        })

        let childWindow, loading;
        $(document).on('click', '#SimpanSaldo', function(e) {
            e.preventDefault()

            var tahun = $('select#tahun').val()
            var bulan = $('select#bulan').val()
            if (bulan < 1) {
                bulan = 0
            }

            var nama_bulan = namaBulan(bulan)

            var pesan = nama_bulan + " sampai Desember "
            if (bulan == '12') {
                pesan = nama_bulan + " "
            }

            loading = Swal.fire({
                title: "Mohon Menunggu..",
                html: "Menyimpan Saldo Bulan " + pesan + tahun,
                timerProgressBar: true,
                allowOutsideClick: false,
                didOpen: () => {
                    Swal.showLoading();
                }
            })

            childWindow = window.open('/simpan_saldo?bulan=00&tahun=' + tahun + '&bulan=' + bulan, '_blank');
        })

        $(document).on('click', '#GenerateSaldo', function(e) {
            e.preventDefault()

            var tahun = $('select#tahun').val()
            var bulan = $('select#bulan').val()
            var includeSaldoAwal = (!bulan || parseInt(bulan, 10) < 1)

            if (includeSaldoAwal) {
                bulan = '00'
            } else {
                bulan = String(bulan).padStart(2, '0')
            }

            var label_awal = (bulan === '00') ? 'Saldo Awal Tahun' : namaBulan(bulan)
            var totalBulan = includeSaldoAwal ? 13 : (13 - parseInt(bulan, 10))

            Swal.fire({
                title: "Mohon Menunggu..",
                html: '<div id="gen-progress-info">Mempersiapkan generate saldo...</div>' +
                      '<div class="progress mt-2" style="height: 18px;">' +
                      '<div id="gen-progress-bar" class="progress-bar progress-bar-striped progress-bar-animated bg-warning" role="progressbar" style="width: 0%">0%</div>' +
                      '</div>',
                allowOutsideClick: false,
                showConfirmButton: false,
                didOpen: () => {
                    Swal.showLoading();
                }
            })

            var currentBulan = bulan
            var processed = 0

            function labelBulan(b) {
                if (b === '00') return 'Saldo Awal Tahun'
                var n = namaBulan(b)
                return n ? n : b
            }

            function runStep() {
                var bulanStr = currentBulan
                var url = '/generate_saldo?format=json&tahun=' + tahun + '&bulan=' + bulanStr

                fetch(url, {
                    method: 'GET',
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                })
                .then(function(r) { return r.json() })
                .then(function(data) {
                    if (data.status !== 'ok') {
                        throw new Error(data.message || 'Gagal generate bulan ' + bulanStr)
                    }

                    processed++
                    var pct = Math.round((processed / totalBulan) * 100)
                    var bar = document.getElementById('gen-progress-bar')
                    var info = document.getElementById('gen-progress-info')
                    if (bar) {
                        bar.style.width = pct + '%'
                        bar.textContent = pct + '%'
                    }
                    if (info) {
                        info.textContent = 'Generate ' + labelBulan(bulanStr) + ' ' + tahun +
                            ' (' + data.rekening_count + ' rekening) — ' + processed + '/' + totalBulan
                    }

                    if (data.done) {
                        Swal.fire({
                            icon: 'success',
                            title: 'Selesai',
                            html: 'Generate saldo ' + label_awal + ' s/d Desember ' + tahun + ' berhasil.<br>' +
                                  'Total ' + processed + ' step diproses.',
                            confirmButtonText: 'OK'
                        }).then(function() {
                            window.location.reload()
                        })
                        return
                    }

                    currentBulan = data.next_bulan
                    setTimeout(runStep, 150)
                })
                .catch(function(err) {
                    Swal.fire({
                        icon: 'error',
                        title: 'Gagal',
                        text: err.message || 'Terjadi kesalahan saat generate saldo',
                        confirmButtonText: 'OK'
                    })
                })
            }

            setTimeout(runStep, 200)
        })

        window.addEventListener('message', function(event) {
            if (event.data === 'closed') {
                loading.close()
                window.location.reload()
            }
        })

        function namaBulan(bulan) {
            switch (bulan) {
                case '01':
                    return 'Januari';
                    break;
                case '02':
                    return 'Februari';
                    break;
                case '03':
                    return 'Maret';
                    break;
                case '04':
                    return 'April';
                    break;
                case '05':
                    return 'Mei';
                    break;
                case '06':
                    return 'Juni';
                    break;
                case '07':
                    return 'Juli';
                    break;
                case '08':
                    return 'Agustus';
                    break;
                case '09':
                    return 'September';
                    break;
                case '10':
                    return 'Oktober';
                    break;
                case '11':
                    return 'November';
                    break;
                case '12':
                    return 'Desember';
                    break;
            }

            return 'Januari';
        }

        // Bootstrap validation initializer
        (function() {
            'use strict';
            window.addEventListener('load', function() {
                var forms = document.getElementsByClassName('needs-validation');
                var validation = Array.prototype.filter.call(forms, function(form) {
                    form.addEventListener('submit', function(event) {
                        if (form.checkValidity() === false) {
                            event.preventDefault();
                            event.stopPropagation();
                        }
                        form.classList.add('was-validated');
                    }, false);
                });
            }, false);
        })();
    </script>
@endsection
