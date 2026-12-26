import MainLayout from '@/layouts/MainLayout';

const sections: { title: string; items: string[] }[] = [
    {
        title: 'Data yang kami simpan',
        items: [
            'Akun: nama, email, foto profil bila ada, dan password dalam bentuk teracak.',
            'Login Google atau Facebook: nama, email, foto profil, dan nomor ID akun dari penyedianya. Kami tidak menerima password akun Google atau Facebook Anda.',
            'Pesanan: jadwal, kursi, makanan, promo, poin, jumlah, dan status pembayaran.',
            'Aktivitas di situs: film favorit, artikel yang disukai atau disimpan, dan komentar. Komentar tampil untuk umum bersama nama Anda.',
            'Data teknis: alamat IP, jenis browser, dan cookie sesi yang membuat Anda tetap masuk.',
        ],
    },
    {
        title: 'Untuk apa data dipakai',
        items: [
            'Membuat akun dan mengenali Anda saat masuk.',
            'Memproses pesanan, menghitung promo dan poin, serta memeriksa tiket di bioskop.',
            'Mengirim email verifikasi, e-tiket, serta kabar bila jadwal diubah atau dibatalkan.',
            'Menjaga keamanan situs.',
            'Data dari Google dan Facebook hanya dipakai untuk masuk dan mengisi profil. Kami tidak menjual data Anda dan tidak memakainya untuk iklan.',
        ],
    },
    {
        title: 'Pihak lain yang terlibat',
        items: [
            'Midtrans menerima nama, email, dan rincian pesanan untuk memproses pembayaran. Data kartu diisi di halaman Midtrans dan tidak kami simpan.',
            'Penyedia hosting dan email kami menyimpan dan mengirimkan data atas nama kami.',
            'Sebagian gambar dan huruf dimuat dari layanan luar, sehingga layanan itu bisa melihat alamat IP Anda.',
            'Asisten AI untuk pengelola bioskop memakai data jadwal dan jumlah penjualan. Nama, email, dan data pribadi pembeli tidak dikirim ke layanan AI.',
        ],
    },
    {
        title: 'Mengubah dan menghapus data',
        items: [
            'Nama dan email bisa diubah di Settings, bagian Profile.',
            'Akun bisa dihapus di halaman yang sama, setelah tidak ada pesanan yang belum dibayar atau tiket yang belum lewat jadwalnya.',
            'Menghapus akun membutuhkan password. Bila Anda mendaftar lewat Google atau Facebook, keluar dulu lalu buat password lewat "Forgot password" di halaman masuk.',
            'Saat akun dihapus, nama, email, foto, tautan login Google dan Facebook, favorit, dan komentar Anda ikut dihapus. Riwayat pesanan tetap disimpan tanpa nama untuk catatan penjualan.',
            'Akses lewat Google atau Facebook juga bisa dicabut dari pengaturan akun Anda di sana.',
        ],
    },
];

export default function Privacy() {
    return (
        <MainLayout title="Kebijakan Privasi">
            <article className="mx-auto max-w-3xl px-4 py-12 lg:px-8">
                <h1 className="text-3xl font-extrabold tracking-tight md:text-4xl">Kebijakan Privasi</h1>
                <p className="mt-2 text-sm text-gray-500 dark:text-zinc-400">Berlaku sejak 26 Desember 2026</p>
                <p className="mt-6 leading-relaxed text-gray-700 dark:text-zinc-300">
                    Cinaptic adalah aplikasi pemesanan tiket bioskop yang dibuat untuk GDGoC IPB Tech League 2026. Film dan jadwalnya fiktif, dan
                    pembayarannya memakai mode uji, jadi tidak ada uang sungguhan yang ditarik. Halaman ini menjelaskan data apa yang kami simpan dan
                    untuk apa.
                </p>

                {sections.map((section) => (
                    <section key={section.title} className="mt-10">
                        <h2 className="text-xl font-bold">{section.title}</h2>
                        <ul className="mt-4 list-disc space-y-2 pl-5 leading-relaxed text-gray-700 dark:text-zinc-300">
                            {section.items.map((item) => (
                                <li key={item}>{item}</li>
                            ))}
                        </ul>
                    </section>
                ))}

                <section className="mt-10">
                    <h2 className="text-xl font-bold">Pertanyaan</h2>
                    <p className="mt-4 leading-relaxed text-gray-700 dark:text-zinc-300">
                        Balas email yang Anda terima dari Cinaptic, misalnya email verifikasi atau e-tiket.
                    </p>
                </section>
            </article>
        </MainLayout>
    );
}
