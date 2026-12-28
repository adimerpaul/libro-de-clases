import unittest,sqlite3
from service import Service,CATALOG
class Tests(unittest.TestCase):
    def setUp(self):
        self.s=Service(sqlite3.connect(":memory:"),lambda a,s,subject,t,action: s=="school1" and (a=="staff" or (a=="parent" and subject=="student1" and not t["sensitive"] and action in ("request","read"))))
        self.r=self.s.request("parent","school1","student1","C04","2026","digital")
    def test_catalog(self): self.assertEqual(len(CATALOG),34)
    def test_flow(self):
        self.s.transition("staff","school1",self.r,"revision")
        self.s.transition("staff","school1",self.r,"aprobada")
        self.assertEqual(self.s.get("parent","school1",self.r)["status"],"aprobada")
    def test_tenant(self):
        with self.assertRaises(LookupError): self.s.get("staff","school2",self.r)
    def test_sensitive(self):
        with self.assertRaises(PermissionError): self.s.request("parent","school1","student1","C25","2026","digital")
    def test_invalid(self):
        with self.assertRaises(ValueError): self.s.transition("staff","school1",self.r,"aprobada")
    def test_no_fake_pdf(self):
        self.s.transition("staff","school1",self.r,"revision")
        self.s.transition("staff","school1",self.r,"aprobada")
        with self.assertRaises(ValueError): self.s.transition("staff","school1",self.r,"disponible")
if __name__=="__main__": unittest.main()

