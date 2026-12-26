import { Head, Link, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { FormEventHandler } from 'react';

import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import AuthLayout from '@/layouts/auth-layout';

interface VerifyEmailProps {
    status?: string;
    email: string;
    continueUrl: string | null;
}

const primaryButton = 'w-full bg-red-600 text-white transition-colors hover:bg-red-700';

export default function VerifyEmail({ status, email, continueUrl }: VerifyEmailProps) {
    const { post, processing } = useForm({});

    const submit: FormEventHandler = (e) => {
        e.preventDefault();

        post(route('verification.send'));
    };

    if (status === 'verified' && continueUrl) {
        return (
            <AuthLayout title="Email berhasil diverifikasi" description={`Akun ${email} sudah siap dipakai.`}>
                <Head title="Email terverifikasi" />

                <Button asChild className={primaryButton}>
                    <Link href={continueUrl}>Lanjut</Link>
                </Button>
            </AuthLayout>
        );
    }

    const logoutLink = (label: string) => (
        <TextLink
            href={route('logout')}
            method="post"
            className="mx-auto block text-sm font-semibold text-gray-500 hover:text-red-600 dark:text-zinc-400 dark:hover:text-red-500"
        >
            {label}
        </TextLink>
    );

    if (status === 'verification-wrong-account') {
        return (
            <AuthLayout
                title="Tautan ini untuk akun lain"
                description={`Kamu sedang masuk sebagai ${email}. Keluar dulu, masuk dengan akun yang baru didaftarkan, lalu buka lagi tautan di emailnya.`}
            >
                <Head title="Verifikasi email" />

                <div className="text-center">{logoutLink('Keluar')}</div>
            </AuthLayout>
        );
    }

    return (
        <AuthLayout title="Verifikasi email" description={`Buka tautan yang kami kirim ke ${email}. Bila tidak ada, periksa folder spam.`}>
            <Head title="Verifikasi email" />

            {status === 'verification-link-sent' && (
                <div role="status" className="mb-4 text-center text-sm font-medium text-green-600 dark:text-green-400">
                    Tautan baru sudah dikirim. Berlaku 60 menit.
                </div>
            )}

            {status === 'verification-link-expired' && (
                <div role="alert" className="mb-4 text-center text-sm font-medium text-red-600 dark:text-red-400">
                    Tautan itu sudah tidak berlaku. Kirim ulang untuk mendapat tautan baru.
                </div>
            )}

            <form onSubmit={submit} className="space-y-6 text-center">
                <Button className={primaryButton} disabled={processing}>
                    {processing && <LoaderCircle className="mr-2 h-4 w-4 animate-spin" />}
                    Kirim ulang email verifikasi
                </Button>

                {logoutLink('Keluar')}
            </form>
        </AuthLayout>
    );
}
