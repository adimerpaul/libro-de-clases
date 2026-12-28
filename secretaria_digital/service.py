"""Servicio de referencia. Adaptadores de identidad y fuentes son obligatorios."""
import json, sqlite3, uuid
from pathlib import Path
CATALOG = {x["id"]:x for x in json.loads(Path(__file__).with_name("catalogo.json").read_text())}
TRANSITIONS = {"recibida":{"revision","rechazada"},"revision":{"aprobada","rechazada"},
 "aprobada":{"disponible","lista_retiro","anulada"},"disponible":{"anulada"},
 "lista_retiro":{"entregada","anulada"},"entregada":{"anulada"}}
class Service:
    def __init__(self, db, authorize):
        self.db, self.authorize = db, authorize
        db.row_factory = sqlite3.Row
        db.executescript(Path(__file__).with_name("schema.sql").read_text())
    def require(self, actor, school, subject, typ, action):
        if not self.authorize(actor, school, subject, CATALOG[typ], action):
            raise PermissionError("Acceso denegado")
    def request(self, actor, school, subject, typ, period, delivery):
        self.require(actor,school,subject,typ,"request")
        if not period.strip() or delivery not in ("digital","physical"): raise ValueError("Solicitud inválida")
        rid = str(uuid.uuid4())
        with self.db:
            self.db.execute("INSERT INTO certificate_requests(id,school,actor,subject,type,period,delivery,status) VALUES(?,?,?,?,?,?,?,?)",(rid,school,actor,subject,typ,period,delivery,"recibida"))
            self.audit(rid,actor,"recibida",None)
        return rid
    def audit(self,rid,actor,event,reason):
        self.db.execute("INSERT INTO certificate_audit(request_id,actor,event,reason) VALUES(?,?,?,?)",(rid,actor,event,reason))
    def get(self,actor,school,rid,action="read"):
        r=self.db.execute("SELECT * FROM certificate_requests WHERE id=? AND school=?",(rid,school)).fetchone()
        if r is None: raise LookupError("No disponible")
        self.require(actor,school,r["subject"],r["type"],action)
        return dict(r)
    def transition(self,actor,school,rid,target,reason=None):
        r=self.get(actor,school,rid,target)
        if target not in TRANSITIONS.get(r["status"],set()): raise ValueError("Transición inválida")
        if target in ("rechazada","anulada") and not (reason or "").strip(): raise ValueError("Motivo obligatorio")
        if target in ("disponible","lista_retiro"):
            raise ValueError("Usar adaptador de emisión documental, no transición manual")
        with self.db:
            changed=self.db.execute("UPDATE certificate_requests SET status=?, reason=? WHERE id=? AND school=? AND status=?",(target,reason,rid,school,r["status"])).rowcount
            if changed!=1: raise RuntimeError("Conflicto de actualización")
            if target=="anulada":
                self.db.execute("UPDATE certificate_documents SET revoked_at=CURRENT_TIMESTAMP WHERE request_id=?",(rid,))
            self.audit(rid,actor,target,reason)

