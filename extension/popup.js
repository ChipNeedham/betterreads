// Reads the two Goodreads sign-in cookies (HttpOnly, so only an extension can read them)
// and sends them to the member's Betterreads account with their API token.
const $ = (id) => document.getElementById(id);
const status = (text, kind) => {
    $('status').textContent = text;
    $('status').className = kind;
};

chrome.storage.local.get(['server', 'token']).then(({ server, token }) => {
    $('server').value = server ?? '';
    $('token').value = token ?? '';
});

async function goodreadsCookie(name) {
    const cookie = await chrome.cookies.get({
        url: 'https://www.goodreads.com/',
        name,
    });
    return cookie?.value;
}

$('connect').addEventListener('click', async () => {
    const server = $('server').value.trim().replace(/\/+$/, '');
    const token = $('token').value.trim();
    if (!server || !token)
        return status('Enter your Betterreads URL and API token.', 'error');

    let origin;
    try {
        origin = new URL(server).origin;
    } catch {
        return status('That Betterreads URL is not valid.', 'error');
    }

    $('connect').disabled = true;
    try {
        // Ask once for permission to call this Betterreads server.
        const origins = [origin + '/*'];
        if (
            !(await chrome.permissions.contains({ origins })) &&
            !(await chrome.permissions.request({ origins }))
        ) {
            return status(
                'Permission to reach Betterreads was denied.',
                'error',
            );
        }

        const [atMain, ubidMain] = await Promise.all([
            goodreadsCookie('at-main'),
            goodreadsCookie('ubid-main'),
        ]);
        if (!atMain || !ubidMain)
            return status(
                'You are not signed in to goodreads.com in this browser.',
                'error',
            );

        await chrome.storage.local.set({ server, token });

        const response = await fetch(server + '/api/v1/goodreads', {
            method: 'PUT',
            headers: {
                Authorization: 'Bearer ' + token,
                Accept: 'application/json',
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                cookies: `at-main=${atMain}; ubid-main=${ubidMain}`,
            }),
        });
        const body = await response.json().catch(() => ({}));

        if (response.ok) status(`Connected as ${body.goodreads_name}.`, 'ok');
        else if (response.status === 401)
            status('Betterreads rejected the API token.', 'error');
        else
            status(
                body.message ?? `Betterreads returned ${response.status}.`,
                'error',
            );
    } catch (error) {
        status(`Could not reach Betterreads: ${error.message}`, 'error');
    } finally {
        $('connect').disabled = false;
    }
});
