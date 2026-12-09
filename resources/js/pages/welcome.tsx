import { Head, Link, usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { dashboard, login, register } from '@/routes';

export default function Welcome() {
    const { auth, name } = usePage().props;

    return (
        <>
            <Head title="Welcome" />
            <div className="flex min-h-screen flex-col items-center justify-center bg-background p-6 text-foreground">
                <main className="w-full max-w-md space-y-6 text-center">
                    <h1 className="text-3xl font-semibold tracking-tight">
                        {name}
                    </h1>
                    <p className="text-muted-foreground">
                        An unofficial Goodreads API and MCP server for friends.
                        Search books, read shelves, and update your own shelves
                        and ratings from scripts or your AI assistant.
                    </p>
                    <div className="flex justify-center gap-3">
                        {auth.user ? (
                            <Button asChild>
                                <Link href={dashboard()}>Dashboard</Link>
                            </Button>
                        ) : (
                            <>
                                <Button asChild>
                                    <Link href={login()}>Log in</Link>
                                </Button>
                                <Button variant="outline" asChild>
                                    <Link href={register()}>Register</Link>
                                </Button>
                            </>
                        )}
                    </div>
                    <p className="text-xs text-muted-foreground">
                        Not affiliated with Goodreads or Amazon.
                    </p>
                </main>
            </div>
        </>
    );
}
