import { Form, Head, router } from '@inertiajs/react';
import { Check, Copy } from 'lucide-react';
import DashboardController from '@/actions/App/Http/Controllers/DashboardController';
import InputError from '@/components/input-error';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useClipboard } from '@/hooks/use-clipboard';
import { dashboard } from '@/routes';

type Token = {
    id: number;
    name: string;
    last_used_at: string | null;
    created_at: string;
};

type Props = {
    goodreads: {
        connected: boolean;
        name: string | null;
        userId: number | null;
        verifiedAt: string | null;
        expired: boolean;
    };
    tokens: Token[];
    newToken: string | null;
    mcpUrl: string;
    docsUrl: string;
};

function formatDate(value: string | null): string {
    return value
        ? new Date(value).toLocaleDateString(undefined, {
              month: 'short',
              day: 'numeric',
              year: 'numeric',
          })
        : 'Never';
}

function CopyField({ label, value }: { label: string; value: string }) {
    const [copied, copy] = useClipboard();

    return (
        <div className="flex w-full items-center gap-2">
            <Input
                readOnly
                value={value}
                aria-label={label}
                className="flex-1 font-mono text-xs"
            />
            <Button
                type="button"
                variant="outline"
                size="icon"
                onClick={() => copy(value)}
                aria-label={`Copy ${label}`}
            >
                {copied === value ? (
                    <Check className="size-4" />
                ) : (
                    <Copy className="size-4" />
                )}
            </Button>
        </div>
    );
}

export default function Dashboard({
    goodreads,
    tokens,
    newToken,
    mcpUrl,
    docsUrl,
}: Props) {
    return (
        <>
            <Head title="Dashboard" />
            <div className="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-6 p-4">
                <Card>
                    <CardHeader>
                        <div className="flex items-center justify-between gap-4">
                            <CardTitle>Goodreads account</CardTitle>
                            {goodreads.expired ? (
                                <Badge variant="destructive">
                                    Session expired
                                </Badge>
                            ) : goodreads.connected ? (
                                <Badge>Connected</Badge>
                            ) : (
                                <Badge variant="outline">Not connected</Badge>
                            )}
                        </div>
                        <CardDescription>
                            {goodreads.expired
                                ? `Goodreads no longer accepts the saved session for ${goodreads.name}. Reconnect with the Betterreads extension or a new cookie header.`
                                : goodreads.connected
                                  ? `Signed in as ${goodreads.name} (Goodreads #${goodreads.userId}), verified ${formatDate(goodreads.verifiedAt)}.`
                                  : 'Connect your account to read shelves and change your shelves, ratings, and tags.'}
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <Form
                            {...DashboardController.connectGoodreads.form()}
                            options={{ preserveScroll: true }}
                            resetOnSuccess
                            className="space-y-3"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <div className="grid gap-2">
                                        <Label htmlFor="cookies">
                                            {goodreads.connected
                                                ? 'Replace cookies'
                                                : 'Cookie header'}
                                        </Label>
                                        <Input
                                            id="cookies"
                                            name="cookies"
                                            type="password"
                                            autoComplete="off"
                                            placeholder="at-main=…; ubid-main=…"
                                            required
                                        />
                                        <p className="text-xs text-muted-foreground">
                                            Easiest: click Connect in the
                                            Betterreads Chrome extension. Or, on
                                            goodreads.com, open DevTools, go to
                                            Network, reload, click the first
                                            request, and copy the whole{' '}
                                            <code>cookie</code> request header.
                                            Betterreads keeps only{' '}
                                            <code>at-main</code> and{' '}
                                            <code>ubid-main</code>, encrypted.
                                        </p>
                                        <InputError message={errors.cookies} />
                                    </div>
                                    <div className="flex gap-2">
                                        <Button disabled={processing}>
                                            {goodreads.connected
                                                ? 'Update'
                                                : 'Connect'}
                                        </Button>
                                        {goodreads.connected && (
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                onClick={() =>
                                                    router.visit(
                                                        DashboardController.disconnectGoodreads(),
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    )
                                                }
                                            >
                                                Disconnect
                                            </Button>
                                        )}
                                    </div>
                                </>
                            )}
                        </Form>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>API tokens</CardTitle>
                        <CardDescription>
                            Send a token as <code>Authorization: Bearer …</code>{' '}
                            to the REST API or the MCP server.{' '}
                            <a
                                href={docsUrl}
                                className="underline underline-offset-4"
                            >
                                API docs
                            </a>
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        {newToken && (
                            <Alert>
                                <AlertTitle>Token created</AlertTitle>
                                <AlertDescription className="w-full space-y-2">
                                    <p>Copy it now. You won't see it again.</p>
                                    <CopyField
                                        label="new token"
                                        value={newToken}
                                    />
                                </AlertDescription>
                            </Alert>
                        )}

                        <Form
                            {...DashboardController.createToken.form()}
                            options={{ preserveScroll: true }}
                            resetOnSuccess
                            className="flex items-start gap-2"
                        >
                            {({ processing, errors }) => (
                                <div className="flex w-full flex-col gap-1">
                                    <div className="flex gap-2">
                                        <Input
                                            name="name"
                                            placeholder="Token name, such as Claude Desktop"
                                            aria-label="Token name"
                                            required
                                        />
                                        <Button disabled={processing}>
                                            New token
                                        </Button>
                                    </div>
                                    <InputError message={errors.name} />
                                </div>
                            )}
                        </Form>

                        {tokens.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                No tokens yet.
                            </p>
                        ) : (
                            <ul className="divide-y rounded-md border">
                                {tokens.map((token) => (
                                    <li
                                        key={token.id}
                                        className="flex items-center justify-between gap-4 px-3 py-2"
                                    >
                                        <div className="min-w-0">
                                            <p className="truncate text-sm font-medium">
                                                {token.name}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                Created{' '}
                                                {formatDate(token.created_at)} ·
                                                Last used{' '}
                                                {formatDate(token.last_used_at)}
                                            </p>
                                        </div>
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            className="text-destructive"
                                            onClick={() =>
                                                router.visit(
                                                    DashboardController.revokeToken(
                                                        token.id,
                                                    ),
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
                                            Revoke
                                        </Button>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>MCP server</CardTitle>
                        <CardDescription>
                            Add this URL to your AI client as a remote MCP
                            server, with one of your tokens as the bearer token.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <CopyField label="MCP URL" value={mcpUrl} />
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
    ],
};
