const http = require('http');
const WebSocket = require('ws');

const PORT = parseInt(process.env.REALTIME_PORT || '8080', 10);
const API_BASE = process.env.API_BASE || 'http://localhost';
const EMIT_SECRET = process.env.REALTIME_EMIT_SECRET || '';

const connections = new Map(); // userId -> Set<ws>

function addConnection(userId, ws) {
  const key = String(userId);
  if (!connections.has(key)) connections.set(key, new Set());
  connections.get(key).add(ws);
}

function removeConnection(userId, ws) {
  const key = String(userId);
  const set = connections.get(key);
  if (!set) return;
  set.delete(ws);
  if (!set.size) connections.delete(key);
}

function broadcastToUser(userId, payload) {
  const set = connections.get(String(userId));
  if (!set) return;
  const msg = JSON.stringify(payload);
  for (const ws of set) {
    if (ws.readyState === WebSocket.OPEN) ws.send(msg);
  }
}

async function verifyToken(token) {
  try {
    const res = await fetch(API_BASE + '/api/auth.php?action=me', {
      headers: { Authorization: 'Bearer ' + token }
    });
    const data = await res.json();
    if (!res.ok || data.success === false) return null;
    return data.data || data;
  } catch {
    return null;
  }
}

const server = http.createServer((req, res) => {
  if (req.method === 'GET' && req.url === '/health') {
    res.writeHead(200, { 'Content-Type': 'text/plain' });
    res.end('ok');
    return;
  }

  if (req.method === 'POST' && req.url === '/emit') {
    if (EMIT_SECRET) {
      const incoming = req.headers['x-emit-secret'];
      if (!incoming || incoming !== EMIT_SECRET) {
        res.writeHead(403, { 'Content-Type': 'application/json' });
        res.end(JSON.stringify({ ok: false }));
        return;
      }
    }

    let body = '';
    req.on('data', chunk => { body += chunk; });
    req.on('end', () => {
      try {
        const payload = JSON.parse(body || '{}');
        const userId = payload.user_id;
        if (!userId) {
          res.writeHead(400, { 'Content-Type': 'application/json' });
          res.end(JSON.stringify({ ok: false }));
          return;
        }
        broadcastToUser(userId, {
          event: payload.event || 'message',
          data: payload.data || {}
        });
        res.writeHead(200, { 'Content-Type': 'application/json' });
        res.end(JSON.stringify({ ok: true }));
      } catch {
        res.writeHead(400, { 'Content-Type': 'application/json' });
        res.end(JSON.stringify({ ok: false }));
      }
    });
    return;
  }

  res.writeHead(404, { 'Content-Type': 'text/plain' });
  res.end('Not found');
});

const wss = new WebSocket.Server({ noServer: true });

server.on('upgrade', (req, socket, head) => {
  if (req.url !== '/ws') {
    socket.destroy();
    return;
  }
  wss.handleUpgrade(req, socket, head, ws => {
    wss.emit('connection', ws);
  });
});

wss.on('connection', ws => {
  let userId = null;

  ws.on('message', async (data) => {
    let msg;
    try { msg = JSON.parse(data.toString()); } catch { return; }
    if (msg.type === 'auth' && msg.token) {
      const me = await verifyToken(msg.token);
      if (!me || !me.id) {
        ws.send(JSON.stringify({ type: 'auth', ok: false }));
        ws.close();
        return;
      }
      userId = me.id;
      addConnection(userId, ws);
      ws.send(JSON.stringify({ type: 'auth', ok: true }));
    }
  });

  ws.on('close', () => {
    if (userId) removeConnection(userId, ws);
  });
});

server.listen(PORT, () => {
  console.log('Realtime server listening on ' + PORT);
});
