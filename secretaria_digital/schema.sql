PRAGMA foreign_keys=ON;
CREATE TABLE IF NOT EXISTS certificate_requests (
 id TEXT PRIMARY KEY, school TEXT NOT NULL, actor TEXT NOT NULL, subject TEXT NOT NULL,
 type TEXT NOT NULL, period TEXT NOT NULL, delivery TEXT NOT NULL CHECK(delivery IN ('digital','physical')),
 status TEXT NOT NULL CHECK(status IN ('recibida','revision','aprobada','disponible','lista_retiro','entregada','rechazada','anulada')),
 created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, reason TEXT
);
CREATE INDEX IF NOT EXISTS cert_queue ON certificate_requests(school,status);
CREATE TABLE IF NOT EXISTS certificate_documents (
 id TEXT PRIMARY KEY, request_id TEXT NOT NULL UNIQUE REFERENCES certificate_requests(id),
 folio TEXT NOT NULL UNIQUE, token_hash TEXT NOT NULL UNIQUE, snapshot TEXT NOT NULL, template_version TEXT NOT NULL,
 pdf_key TEXT NOT NULL, pdf_hash TEXT NOT NULL, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, revoked_at TEXT
);
CREATE TABLE IF NOT EXISTS certificate_audit (
 id INTEGER PRIMARY KEY, request_id TEXT NOT NULL REFERENCES certificate_requests(id), actor TEXT NOT NULL,
 event TEXT NOT NULL, reason TEXT, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS certificate_settings (
 school TEXT NOT NULL, type TEXT NOT NULL, enabled INTEGER NOT NULL DEFAULT 0, auto_issue INTEGER NOT NULL DEFAULT 0,
 PRIMARY KEY(school,type)
);
CREATE TABLE IF NOT EXISTS certificate_templates (
 school TEXT NOT NULL, type TEXT NOT NULL, version TEXT NOT NULL, template TEXT NOT NULL, PRIMARY KEY(school,type,version)
);
CREATE TABLE IF NOT EXISTS certificate_outbox (
 id INTEGER PRIMARY KEY, request_id TEXT NOT NULL REFERENCES certificate_requests(id), event TEXT NOT NULL,
 sent_at TEXT, UNIQUE(request_id,event)
);

