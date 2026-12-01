import copy
import importlib.util
from pathlib import Path
import unittest

SCRIPT = Path(__file__).resolve().parents[2] / "scripts/verify-pilot-audit.py"
spec = importlib.util.spec_from_file_location("verify_pilot_audit", SCRIPT)
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)


class PilotAuditVerificationTest(unittest.TestCase):
    def setUp(self):
        self.expected = module.read(module.DATA / "independent-audit.json")
        self.snapshot = {"source_sha256": self.expected["snapshot_sha256"]}
        self.actual = {
            "snapshot": self.snapshot.copy(),
            **{
                key: copy.deepcopy(self.expected[key])
                for key in ("ways", "nodes", "all_linear_edges", "pedestrian_candidates")
            },
        }

    def test_complete_audit_matches(self):
        module.compare_audit(self.expected, self.actual, self.snapshot)

    def test_missing_road_context_edges_rejected(self):
        # All pedestrian metrics are unchanged, but road-context segments disappeared.
        self.actual["all_linear_edges"] = self.expected["pedestrian_candidates"]["source_edges"]
        with self.assertRaisesRegex(ValueError, "all_linear_edges"):
            module.compare_audit(self.expected, self.actual, self.snapshot)

    def test_missing_total_rejected(self):
        del self.actual["all_linear_edges"]
        with self.assertRaises(KeyError):
            module.compare_audit(self.expected, self.actual, self.snapshot)


if __name__ == "__main__":
    unittest.main()
