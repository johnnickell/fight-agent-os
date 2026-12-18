"""Render the Simplify entry and stops; see README.md for revision and source traces."""
from pathlib import Path

from diagrams import Diagram, Edge, Node

with Diagram(
    "Pi Simplify intake and recovery | Existing implementation\n"
    "Dotted arrows: ordered runtime paths | Traces and scope: README.md",
    filename=str(Path(__file__).with_suffix("")), outformat="png", show=False, direction="TB",
    graph_attr={"fontname": "DejaVu Sans", "fontsize": "16", "pad": "0.25", "ranksep": "0.55", "dpi": "120",
                "splines": "polyline"},
    node_attr={"shape": "box", "style": "rounded,filled", "fillcolor": "white", "fixedsize": "false",
               "labelloc": "c", "height": "0.68", "fontname": "DejaVu Sans", "fontsize": "12"},
    edge_attr={"fontname": "DejaVu Sans", "fontsize": "10", "style": "dotted"},
):
    intake = Node("1. New Simplify request | Pi workflow-extension.ts\nVerify original Build, candidate and any exact PR", nodeid="intake")
    limits = Node("2. Read saved operator decisions\nrepair-owner.mjs + simplify.mjs", nodeid="limits")
    hold = Node("Resolve unclear decisions read-only\nNo native source change or dispatch", nodeid="hold")
    audit = Node("Keep the review-only or checkout limit\nNo disallowed effects", nodeid="audit")
    follow = Node("Separate linked Build on current develop\nLeave the merged PR and TASK intact", nodeid="follow")
    engineer = Node("Reuse the original Build checkout or restore the open PR\nFresh Engineer, no initial repair charge", nodeid="engineer")
    noop = Node("Stop without Review, QA or Land\nFinish only eligible owned retirement", nodeid="noop")
    assess = Node("Fresh independent Review and applicable QA\nLand only if authorized; keep the same open PR if any", nodeid="assess")

    intake >> Edge(label="Read-only checks") >> limits
    limits >> Edge(label="Unresolved decision") >> hold
    hold >> Edge(label="Append verified limits;\nresume the same request") >> limits
    limits >> Edge(label="Review only or required\ncheckout effect excluded") >> audit
    limits >> Edge(label="Verified merge; follow-up allowed") >> follow
    limits >> Edge(label="Verified unpublished or open PR;\nlocal work allowed") >> engineer
    engineer >> Edge(label="Verified clean, unchanged result") >> noop
    engineer >> Edge(label="Verified cleanup commit;\nrecheck limits at stage admission") >> assess
