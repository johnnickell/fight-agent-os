"""Render the Build publication boundary; see README.md for source traces."""
from pathlib import Path

from diagrams import Cluster, Diagram, Edge, Node

REVISION = "a1d01d29a7ec5c9645961b05d3bf5dc07e46801d"

with Diagram(
    "Pi Build publication and recovery | existing implementation\n"
    f"Source: {REVISION}\n"
    "Dotted arrows: ordered runtime calls and evidence flow | Traces: README.md",
    filename=str(Path(__file__).with_suffix("")), outformat="png", show=False, direction="TB",
    graph_attr={"fontname": "DejaVu Sans", "fontsize": "16", "pad": "0.3", "ranksep": "0.8", "dpi": "120"},
    node_attr={"shape": "box", "style": "rounded,filled", "fillcolor": "white", "fixedsize": "false",
               "labelloc": "c", "height": "0.7", "fontname": "DejaVu Sans", "fontsize": "12"},
    edge_attr={"fontname": "DejaVu Sans", "fontsize": "10", "style": "dotted"},
):
    with Cluster("Fight provider | coordinating Pi session"):
        land = Node("stages.mjs\nFirst Land preflight and settlement\nSave verified publication in the outcome", nodeid="land")
        resume = Node("repair-owner.mjs\nTASK-only resume\nMatch session, ledger, receipt and checkout", nodeid="resume")
        admission = Node("stages.mjs + repair-owner.mjs\nRevision preflight and child admission\nRecheck prepared start, branch, PR and head", nodeid="admission")
        hold = Node("Hold affected action\nReconcile original evidence; do not replay", nodeid="hold")
        check = Node("publication.mjs\nVerify publication\nLegacy: prove direct closeout and Board placement", nodeid="check")
        keep = Node("stages.mjs\nKeep prior canonical report bytes\nbefore a fresh assessor can write", nodeid="archive")

    git = Node("Local Git\nRegistered checkout, refs, commit and diff", nodeid="git")
    github = Node("GitHub via gh (read only)\nOpen PR, repository, base, branch and head", nodeid="github")
    sdk = Node("Bundled SDK\nFresh bound stage, not acceptance", nodeid="sdk")

    land >> Edge(label="1: check intended base and PR,\nthen observe settled head") >> check
    resume >> Edge(label="2: check recorded or\nlegacy publication") >> check
    resume >> Edge(label="3: eligible retained checkout only") >> admission
    admission >> Edge(label="4: recheck PR binding") >> check
    admission >> Edge(label="Prepared ledger conflict") >> hold
    check >> Edge(label="Read Git evidence") >> git
    check >> Edge(label="Read open PR") >> github
    check >> Edge(label="Conflict / unverifiable") >> hold
    admission >> Edge(label="5: revised Review / QA") >> keep
    keep >> Edge(label="Verified copy") >> sdk
    keep >> Edge(label="Missing expected / conflicting bytes") >> hold
    admission >> Edge(label="Engineer / Land") >> sdk
