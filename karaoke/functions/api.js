const CORS_HEADERS = {
  'Content-Type': 'application/json; charset=utf-8',
  'Access-Control-Allow-Origin': '*',
  'Access-Control-Allow-Methods': 'GET, POST, OPTIONS',
  'Access-Control-Allow-Headers': 'Content-Type',
};

const KV_KEY = 'sala_karaoke';

function jsonResponse(data, status = 200) {
  return new Response(JSON.stringify(data), { status, headers: CORS_HEADERS });
}

async function readRoom(env) {
  const raw = await env.KARAOKE_KV.get(KV_KEY);
  if (!raw) {
    return { queue: [], rankings: [], updatedAt: Date.now() };
  }
  try {
    const parsed = JSON.parse(raw);
    return {
      queue: Array.isArray(parsed.queue) ? parsed.queue : [],
      rankings: Array.isArray(parsed.rankings) ? parsed.rankings : [],
      updatedAt: parsed.updatedAt || Date.now(),
    };
  } catch {
    return { queue: [], rankings: [], updatedAt: Date.now() };
  }
}

export async function onRequestOptions() {
  return new Response(null, { status: 204, headers: CORS_HEADERS });
}

export async function onRequestGet({ env }) {
  try {
    const data = await readRoom(env);
    return jsonResponse(data);
  } catch (err) {
    return jsonResponse({ error: 'Error al leer KV', detail: err.message }, 500);
  }
}

export async function onRequestPost({ request, env }) {
  try {
    const input = await request.json().catch(() => null);
    if (!input || typeof input !== 'object') {
      return jsonResponse({ error: 'JSON inválido' }, 400);
    }

    const current = await readRoom(env);
    const action = input.action || 'sync';

    if (action === 'add_queue' && input.item) {
      current.queue.push(input.item);
    } else if (action === 'shift_queue') {
      current.queue.shift();
    } else if (action === 'remove_queue' && typeof input.index === 'number') {
      current.queue.splice(input.index, 1);
    } else if (action === 'add_score' && input.entry) {
      current.rankings.push(input.entry);
      current.rankings.sort((a, b) => (Number(b.score) || 0) - (Number(a.score) || 0));
    } else if (action === 'clear_rankings') {
      current.rankings = [];
    }

    current.updatedAt = Date.now();
    await env.KARAOKE_KV.put(KV_KEY, JSON.stringify(current));

    return jsonResponse(current);
  } catch (err) {
    return jsonResponse({ error: 'Error al guardar en KV', detail: err.message }, 500);
  }
}