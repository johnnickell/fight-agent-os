"""Draw the admission recovery path; see README.md for the source trace."""
from pathlib import Path

from diagrams import Diagram, Edge, Node

REVISION = "c468aa9912c89f89cf23051b02ceedcd4971aa07"


def step(label, key):
    return Node(label, nodeid=key)


def flow(label):
    return Edge(label=label, style="dotted", color="#2F577A")


with Diagram(
    "Refused Build stage | existing implementation\n"
    f"Source: {REVISION}\n"
    "Dotted arrows: control flow. Scope: admission recovery only.",
    filename=str(Path(__file__).with_suffix("")),
    outformat="png",
    show=False,
    direction="TB",
    graph_attr={"fontname": "DejaVu Sans", "fontsize": "16", "pad": "0.25", "splines": "polyline"},
    node_attr={"fontname": "DejaVu Sans", "fontsize": "12", "shape": "box",
               "style": "rounded", "fixedsize": "false", "width": "0", "height": "0.5"},
    edge_attr={"fontname": "DejaVu Sans", "fontsize": "10"},
):
    start = step("1. Build resume or stage request\nMatch the settled refusal, owner and candidate", "start")
    uncertain = step("Stop: reconcile with the owning Pi session\nDo not replay", "uncertain")
    ext = step("2a. Current Pi extension loader\nVerify required extensions for this role", "extensions")
    backup = step("2b. Build backup storage\nCheck that a collided path is vacant, or\nverify retained bytes against the saved digest", "backup")
    report = step("2c. Original independent report\nVerify canonical evidence and owner identity", "report")
    decide = step("3. Is the required proof verified?", "decide")
    hold = step("Hold: name the missing proof and its owner\nNo new dispatch", "hold")
    retry = step("One fresh attempt through normal admission\nSame stage, head and repair accounting\nVerified resume does not auto-dispatch", "retry")

    start >> flow("start uncertain") >> uncertain
    start >> flow("extension refusal") >> ext
    start >> flow("backup refusal") >> backup
    start >> flow("report refusal") >> report
    backup >> flow("if report-bearing") >> report
    backup >> flow("otherwise") >> decide
    ext >> flow("loader evidence") >> decide
    report >> flow("report evidence") >> decide
    decide >> flow("no") >> hold
    decide >> flow("yes") >> retry
