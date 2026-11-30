@php
    // Header Excel ditangani oleh controller, jangan kirim di sini
    //
    // Preview HTML dibuka langsung di browser, bukan lewat Dompdf. Pada mode
    // ini logo memakai URL publik /storage/logo/... dan header dibungkus
    // <thead> dari tabel wrapper supaya browser mengulangnya di setiap
    // halaman saat dicetak.
    $isPreview = ($type ?? null) === 'preview';
    $logoSrc = $isPreview ? '/storage/logo/' . $logo : '../storage/app/public/logo/' . $logo;
    $printOrientation = $print_orientation ?? null;
@endphp

<!DOCTYPE html>
<html lang="en" translate="no">

<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>{{ ucwords(str_replace('_', ' ', $laporan)) }}</title>
    <style>
        * {
            font-family: Arial, Helvetica, sans-serif;
        }

        html {
            margin: 75.59px;
            margin-left: 94.48px;
        }

        ul,
        ol {
            margin-left: -10px;
            page-break-inside: auto !important;
        }

        header {
            position: fixed;
            top: -10px;
            left: 0px;
            right: 0px;
        }

        @if ($isPreview)
            /* Layar: header ikut alur dokumen supaya tidak menimpa tabel. */
            header {
                position: static;
                top: auto;
                left: auto;
                right: auto;
            }

            main {
                top: auto !important;
            }

            /* Wrapper tabel: <thead> berisi header akan diulang browser
               secara otomatis di setiap halaman saat dicetak. */
            table.print-wrapper {
                width: 100%;
                border-collapse: collapse;
            }

            table.print-wrapper > thead > tr > td,
            table.print-wrapper > tbody > tr > td {
                padding: 0 !important;
            }

            @page {
                margin: 40px;
                @if ($printOrientation)
                    size: A4 {{ $printOrientation }};
                @endif
            }

            @media print {

                html {
                    margin: 0 !important;
                }

                body {
                    margin: 0 !important;
                }

                main {
                    margin: 0 !important;
                    padding: 0 !important;
                }
            }
        @endif

        table tr th,
        table tr td,
        table tr td table.p tr td {
            padding: 2px 4px !important;
        }

        table tr td table tr td {
            padding: 0 !important;
        }

        table.p0 tr th,
        table.p0 tr td {
            padding: 0px !important;
        }

        .break {
            page-break-after: always;
        }

        li {
            text-align: justify;
        }

        .l {
            border-left: 1px solid #000;
        }

        .t {
            border-top: 1px solid #000;
        }

        .r {
            border-right: 1px solid #000;
        }

        .b {
            border-bottom: 1px solid #000;
        }
    </style>
</head>

<body>
    @php
        $style = 'position: relative; top: 60px; font-size: 12px; padding-bottom: 37.79px;';
        if ($laporan == 'surat_pengantar') {
            $style = 'margin-top: 80px; font-size: 12px; padding-bottom: 37.79px;';
        }
        if ($isPreview) {
            // Header sudah ikut alur dokumen, jadi tidak perlu offset atas.
            $style = 'font-size: 12px; padding-bottom: 37.79px;';
        }
    @endphp

    @if ($isPreview)
        <table class="print-wrapper">
            <thead>
                <tr>
                    <td>
                        @include('pelaporan.layout.header')
                    </td>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>
                        <main style="{{ $style }}">
                            @yield('content')
                        </main>
                    </td>
                </tr>
            </tbody>
        </table>
    @else
        @include('pelaporan.layout.header')

        <main style="{{ $style }}">
            @yield('content')
        </main>
    @endif

    @if ($isPreview)
        <script>
            // Preview laporan langsung membuka dialog print browser.
            window.addEventListener('load', function() {
                setTimeout(function() {
                    window.print();
                }, 250);
            });
        </script>
    @endif
</body>

</html>
