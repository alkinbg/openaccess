import importlib.util
import json
from pathlib import Path
import unittest

SCRIPT = Path(__file__).resolve().parents[2] / "scripts/extract-ruse-pbf.py"
spec = importlib.util.spec_from_file_location("extract_ruse_pbf", SCRIPT)
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)
TIMESTAMP = "2026-01-01T00:00:00Z"
XML = b"""<osm version="0.6">
<node id="1" lat="43.847" lon="25.951" user="test-only"/>
<node id="2" lat="43.847" lon="25.952"><tag k="kerb" v="lowered"/></node>
<way id="101"><nd ref="2"/><nd ref="1"/><tag k="highway" v="footway"/><tag k="incline" v="-4%"/></way>
</osm>"""


class PbfPreparationTest(unittest.TestCase):
    def test_order_and_metadata(self):
        data = json.loads(module.convert_xml(XML, TIMESTAMP))
        self.assertEqual(data["osm3s"]["source_method"], "geofabrik-pbf")
        self.assertEqual(data["osm3s"]["timestamp_osm_base"], TIMESTAMP)
        self.assertNotIn("user", data["elements"][0])
        self.assertNotIn("width", data["elements"][2]["tags"])
        self.assertEqual(data["elements"][2]["nodes"], [2, 1])
        self.assertEqual(data["elements"][2]["tags"]["incline"], "-4%")
        self.assertEqual(data["elements"][1]["tags"]["kerb"], "lowered")

    def test_missing_reference_rejected(self):
        with self.assertRaises(ValueError):
            module.convert_xml(XML.replace(b'ref="2"', b'ref="99"'), TIMESTAMP)

    def test_bad_timestamp_rejected(self):
        with self.assertRaises(ValueError):
            module.convert_xml(XML, "2026-02-31T00:00:00Z")

    def test_doctype_rejected(self):
        with self.assertRaises(ValueError):
            module.convert_xml(b"<!DOCTYPE osm>" + XML, TIMESTAMP)

    def test_duplicate_node_rejected(self):
        with self.assertRaises(ValueError):
            module.convert_xml(XML.replace(b'<node id="2"', b'<node id="1"'), TIMESTAMP)

    def test_unsupported_object_rejected(self):
        with self.assertRaises(ValueError):
            module.convert_xml(XML.replace(b"</osm>", b'<relation id="9"/></osm>'), TIMESTAMP)


if __name__ == "__main__":
    unittest.main()
