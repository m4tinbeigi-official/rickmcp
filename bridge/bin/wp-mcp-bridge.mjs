#!/usr/bin/env node
/**
 * Zero-dependency MCP Stdio <-> WordPress Streamable HTTP Bridge.
 * Usage: npx @m4tinbeigi/wp-mcp-bridge --url https://example.com/wp-json/wp-mcp/v1/mcp --token wpmcp_live_...
 */

import readline from 'node:readline';

function parseArgs(argv) {
	const out = {
		url: process.env.WP_MCP_URL || '',
		token: process.env.WP_MCP_TOKEN || '',
	};
	for (let i = 0; i < argv.length; i += 1) {
		if (argv[i] === '--url' && argv[i + 1]) out.url = argv[++i];
		else if (argv[i] === '--token' && argv[i + 1]) out.token = argv[++i];
	}
	return out;
}

const config = parseArgs(process.argv.slice(2));
if (!config.url || !config.token) {
	process.stderr.write('Usage: wp-mcp-bridge --url <MCP_ENDPOINT_URL> --token <BEARER_TOKEN>\n');
	process.exit(1);
}

let sessionId = '';

const rl = readline.createInterface({
	input: process.stdin,
	crlfDelay: Infinity,
});

rl.on('line', async (line) => {
	const trimmed = line.trim();
	if (!trimmed) return;

	let msg;
	try {
		msg = JSON.parse(trimmed);
	} catch (err) {
		process.stdout.write(JSON.stringify({
			jsonrpc: '2.0',
			id: null,
			error: { code: -32700, message: `Parse error: ${err.message}` },
		}) + '\n');
		return;
	}

	const headers = {
		'Content-Type': 'application/json',
		'Authorization': `Bearer ${config.token}`,
	};
	if (sessionId) {
		headers['Mcp-Session-Id'] = sessionId;
	}

	try {
		const res = await fetch(config.url, {
			method: 'POST',
			headers,
			body: JSON.stringify(msg),
		});

		const newSess = res.headers.get('mcp-session-id');
		if (newSess) sessionId = newSess;

		if (res.status === 202) return;

		const text = await res.text();
		if (text) {
			process.stdout.write(`${text.trim()}\n`);
		}
	} catch (err) {
		if (msg.id !== undefined) {
			process.stdout.write(JSON.stringify({
				jsonrpc: '2.0',
				id: msg.id,
				error: { code: -32000, message: `Upstream HTTP error: ${err.message}` },
			}) + '\n');
		}
	}
});
