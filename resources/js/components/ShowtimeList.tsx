import { Showtime } from '@/types';
import { Link } from '@inertiajs/react';
import { useState } from 'react';

interface Props {
    groupedShowtimes: Record<string, Showtime[]>;
}

const formatRupiah = (number: number) =>
    new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', minimumFractionDigits: 0 }).format(number);

const unique = (values: (string | undefined)[]) =>
    [...new Set(values.filter((value): value is string => !!value))].sort((a, b) => a.localeCompare(b, 'id', { numeric: true }));

/** Satu baris pilihan. Tidak ditampilkan bila pilihannya hanya satu. */
function FilterRow({
    label,
    options,
    selected,
    onSelect,
}: {
    label: string;
    options: string[];
    selected: string;
    onSelect: (value: string) => void;
}) {
    if (options.length < 2) return null;

    return (
        <div role="group" aria-label={label} className="flex flex-wrap items-center gap-2">
            <span className="w-16 text-sm font-medium text-gray-500 dark:text-zinc-400">{label}</span>
            {['', ...options].map((option) => (
                <button
                    key={option}
                    type="button"
                    aria-pressed={selected === option}
                    onClick={() => onSelect(option)}
                    className={`rounded-full border px-4 py-2 text-sm font-semibold transition-colors ${
                        selected === option
                            ? 'border-red-600 bg-red-600 text-white'
                            : 'border-gray-300 bg-white text-gray-700 hover:border-red-500 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300'
                    }`}
                >
                    {option || 'Semua'}
                </button>
            ))}
        </div>
    );
}

function ShowtimeCard({ showtime }: { showtime: Showtime }) {
    const capacity = showtime.studio?.capacity ?? 0;
    const soldOut = showtime.seats_left === 0;
    const almostFull = showtime.seats_left <= capacity * 0.2;

    return (
        <div className="group flex flex-col justify-between rounded-xl border border-gray-200 bg-gray-50 p-5 transition-all hover:border-red-500 hover:shadow-md dark:border-zinc-700 dark:bg-zinc-950 dark:hover:border-red-500">
            <div>
                <div className="mb-3 flex items-start justify-between gap-3 border-b border-gray-200 pb-3 dark:border-zinc-800">
                    <div>
                        <p className="font-bold text-gray-900 dark:text-white">{showtime.studio?.name}</p>
                        <p className="text-xs text-gray-500 dark:text-zinc-400">{showtime.studio?.type}</p>
                    </div>
                    <p className="text-sm font-bold whitespace-nowrap text-red-600 dark:text-red-500">{formatRupiah(showtime.price)}</p>
                </div>
                <div className="mb-3 flex items-end justify-between">
                    <p className="text-3xl font-black tracking-tighter text-gray-900 dark:text-white">{showtime.start_time?.substring(0, 5)}</p>
                    <p className="text-xs font-medium text-gray-500 dark:text-zinc-500">s/d {showtime.end_time?.substring(0, 5)}</p>
                </div>
                <p className={`mb-5 text-xs font-medium ${almostFull ? 'text-red-600 dark:text-red-400' : 'text-gray-500 dark:text-zinc-400'}`}>
                    {soldOut ? 'Semua kursi sudah dipesan' : `Sisa ${showtime.seats_left} dari ${capacity} kursi`}
                </p>
            </div>
            {soldOut ? (
                <span className="block w-full rounded-lg bg-gray-200 py-2.5 text-center text-sm font-bold text-gray-500 dark:bg-zinc-800 dark:text-zinc-400">
                    Habis
                </span>
            ) : (
                <Link
                    href={`/booking/${showtime.id}`}
                    className="block w-full rounded-lg bg-red-600 py-2.5 text-center text-sm font-bold text-white transition-colors hover:bg-red-700"
                >
                    Pilih Kursi
                </Link>
            )}
        </div>
    );
}

/** Jadwal satu film per tanggal, dengan saringan tipe dan nama studio. */
export default function ShowtimeList({ groupedShowtimes }: Props) {
    const [type, setType] = useState('');
    const [studio, setStudio] = useState('');

    const studios = Object.values(groupedShowtimes)
        .flat()
        .map((showtime) => showtime.studio);
    const days = Object.entries(groupedShowtimes)
        .map(([date, showtimes]) => ({
            date,
            showtimes: showtimes.filter((showtime) => (!type || showtime.studio?.type === type) && (!studio || showtime.studio?.name === studio)),
        }))
        .filter((day) => day.showtimes.length > 0);

    return (
        <>
            <div className="mb-8 flex flex-col gap-3 empty:hidden">
                <FilterRow
                    label="Tipe"
                    options={unique(studios.map((item) => item?.type))}
                    selected={type}
                    onSelect={(value) => {
                        setType(value);
                        setStudio(''); // Studio yang tadi dipilih bisa bertipe lain
                    }}
                />
                <FilterRow
                    label="Studio"
                    options={unique(studios.filter((item) => !type || item?.type === type).map((item) => item?.name))}
                    selected={studio}
                    onSelect={setStudio}
                />
            </div>

            <div className="flex flex-col gap-10">
                {days.map(({ date, showtimes }) => (
                    <div
                        key={date}
                        className="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm md:p-8 dark:border-zinc-800 dark:bg-zinc-900"
                    >
                        <h3 className="mb-6 inline-block rounded-lg bg-gray-100 px-4 py-2 text-lg font-bold text-gray-900 dark:bg-zinc-800 dark:text-white">
                            📅 {new Date(date).toLocaleDateString('id-ID', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' })}
                        </h3>
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                            {showtimes.map((showtime) => (
                                <ShowtimeCard key={showtime.id} showtime={showtime} />
                            ))}
                        </div>
                    </div>
                ))}
            </div>
        </>
    );
}
