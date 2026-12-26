<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title') - MovieFlix</title>

    <script>
        if (localStorage.getItem('theme') === 'light') {
            document.documentElement.classList.remove('dark');
        } else {
            document.documentElement.classList.add('dark');
        }
    </script>

    {{-- Tanpa berkas CSS lain, supaya halaman ini tetap tampil saat situsnya bermasalah --}}
    <style>
        :root {
            --latar: #fafafa;
            --teks: #18181b;
            --kode: #e4e4e7;
            --redup: #71717a;
            --cahaya: rgba(239, 68, 68, 0.1);
        }

        .dark {
            --latar: #09090b;
            --teks: #fafafa;
            --kode: #27272a;
            --redup: #a1a1aa;
            --cahaya: rgba(127, 29, 29, 0.1);
        }

        * {
            box-sizing: border-box;
            margin: 0;
        }

        body {
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            padding: 1.5rem;
            overflow: hidden;
            background: radial-gradient(circle at center, var(--cahaya), var(--latar) 50%) var(--latar);
            color: var(--teks);
            font-family: Inter, sans-serif;
            line-height: 1.5;
            text-align: center;
        }

        h1 {
            color: var(--kode);
            font-size: 10rem;
            font-weight: 900;
            line-height: 1;
            text-shadow: 0 0 20px rgba(220, 38, 38, 0.4);
        }

        .pesan {
            margin-top: 1rem;
            font-size: 1.5rem;
            font-weight: 700;
            line-height: 2rem;
            letter-spacing: 0.1em;
            text-transform: uppercase;
        }

        .keterangan {
            max-width: 28rem;
            margin: 0.5rem auto 0;
            color: var(--redup);
        }

        .tombol {
            display: inline-block;
            margin-top: 2.5rem;
            padding: 0.75rem 2rem;
            border-radius: 9999px;
            background: #dc2626;
            box-shadow: 0 0 15px rgba(220, 38, 38, 0.4);
            color: #fff;
            font-weight: 700;
            text-decoration: none;
            transition: all 0.3s;
        }

        .tombol:hover {
            background: #b91c1c;
            transform: scale(1.05);
        }

        @media (min-width: 768px) {
            h1 {
                font-size: 12rem;
            }

            .pesan {
                font-size: 1.875rem;
                line-height: 2.25rem;
            }
        }
    </style>
</head>

<body>
    <main>
        <h1>@yield('code')</h1>
        <p class="pesan">@yield('message')</p>
        <p class="keterangan">@yield('description')</p>
        <a href="/" class="tombol">KEMBALI KE BERANDA</a>
    </main>
</body>

</html>
