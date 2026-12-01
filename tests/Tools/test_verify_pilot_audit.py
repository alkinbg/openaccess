import copy
import hashlib
import importlib.util
import json
import sys
import tempfile
from unittest import mock
from pathlib import Path
import unittest

SCRIPT = Path(__file__).resolve().parents[2] / "scripts/verify-pilot-audit.py"
spec = importlib.util.spec_from_file_location("verify_pilot_audit", SCRIPT)
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)


class PilotAuditVerificationTest(unittest.TestCase):
    def setUp(self):
        self.expected = module.read(module.DATA / "independent-audit.json")
        self.manifest = module.read(module.DATA / "manifest.json")
        self.spec_digest = hashlib.sha256(
            (module.DATA / "extraction-spec.json").read_bytes()
        ).hexdigest()
        self.actual = {
            "snapshot": {
                "area_key": "ruse-centre-v1",
                "source_kind": "osm",
                "source_sha256": self.manifest["snapshot_sha256"],
                "source_base_at": self.manifest["source_base_at"],
                "query_sha256": self.spec_digest,
                "source_license": "ODbL-1.0",
                "skipped_outside_edges": self.expected["skipped_outside_edges"],
                "skipped_zero_length_edges": self.expected["skipped_zero_length_edges"],
                **dict(zip(("west", "south", "east", "north"), self.manifest["bbox"])),
            },
            "all_nodes": self.manifest["node_count"],
            **{
                key: copy.deepcopy(self.expected[key])
                for key in ("ways", "nodes", "all_linear_edges", "pedestrian_candidates")
            },
        }

    def compare_audit(self):
        module.compare_audit(self.expected, self.actual, self.manifest, self.spec_digest)

    def test_complete_audit_matches(self):
        self.compare_audit()

    def test_archived_audit_does_not_depend_on_new_capture_specification(self):
        with tempfile.TemporaryDirectory() as work:
            root = Path(work)
            (root / "research").mkdir()
            (root / "research/ruse-pbf-extraction.json").write_text('{"revision":2}', encoding="utf-8")
            report = root / "postgis-audit.json"
            report.write_text(json.dumps(self.actual), encoding="utf-8")
            with mock.patch.object(module, "ROOT", root), mock.patch.object(sys, "argv", [str(SCRIPT), str(report)]):
                module.main()

    def test_missing_road_context_edges_rejected(self):
        self.actual["all_linear_edges"] = self.expected["pedestrian_candidates"]["source_edges"]
        with self.assertRaisesRegex(ValueError, "all_linear_edges"):
            self.compare_audit()

    def test_missing_total_rejected(self):
        del self.actual["all_linear_edges"]
        with self.assertRaises(KeyError):
            self.compare_audit()

    def test_stale_independent_hash_rejected_even_when_import_matches_manifest(self):
        self.manifest["snapshot_sha256"] = "a" * 64
        self.actual["snapshot"]["source_sha256"] = self.manifest["snapshot_sha256"]
        with self.assertRaisesRegex(ValueError, "evidence.snapshot_sha256"):
            self.compare_audit()

    def test_stale_independent_source_date_rejected_even_when_import_matches_manifest(self):
        self.manifest["source_base_at"] = "2026-12-01T00:00:00Z"
        self.actual["snapshot"]["source_base_at"] = self.manifest["source_base_at"]
        with self.assertRaisesRegex(ValueError, "evidence.source_base_at"):
            self.compare_audit()

    def test_wrong_archived_specification_rejected_even_when_import_matches_wrong_spec(self):
        self.spec_digest = "b" * 64
        self.actual["snapshot"]["query_sha256"] = self.spec_digest
        with self.assertRaisesRegex(ValueError, "manifest.extraction_spec_sha256"):
            self.compare_audit()

    def test_stale_independent_specification_rejected(self):
        self.manifest["extraction_spec_sha256"] = "b" * 64
        self.spec_digest = self.manifest["extraction_spec_sha256"]
        self.actual["snapshot"]["query_sha256"] = self.spec_digest
        with self.assertRaisesRegex(ValueError, "evidence.extraction_spec_sha256"):
            self.compare_audit()

    def test_missing_evidence_specification_rejected(self):
        del self.expected["extraction_spec_sha256"]
        with self.assertRaises(KeyError):
            self.compare_audit()

    def test_missing_evidence_provenance_rejected(self):
        del self.expected["snapshot_sha256"]
        with self.assertRaises(KeyError):
            self.compare_audit()

    def test_missing_referenced_nodes_rejected_even_when_inside_counts_match(self):
        self.actual["all_nodes"] = self.expected["nodes"]["nodes_inside"]
        with self.assertRaisesRegex(ValueError, "all_nodes"):
            self.compare_audit()

    def test_manifest_way_count_mismatch_rejected(self):
        self.manifest["way_count"] += 1
        with self.assertRaisesRegex(ValueError, "manifest.way_count"):
            self.compare_audit()


if __name__ == "__main__":
    unittest.main()
