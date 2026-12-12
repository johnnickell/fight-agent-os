"""Render the Build publication boundary; see README.md for source traces."""
from pathlib import Path

from diagrams import Cluster, Diagram, Edge, Node

REVISION = "c5d0a41bae7024bcead85e31a268ec5f0eb43a24"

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
        admission = Node("stages.mjs + repair-owner.mjs\nEvery revision preflight and SDK admission\nRecheck receipt, target and publication", nodeid="admission")
        hold = Node("Hold affected action\nReconcile original evidence; do not replay", nodeid="hold")
        check = Node("publication.mjs\nVerify publication\nRetired at settlement: match origin-tracking ref\nLegacy: prove direct closeout and Board placement", nodeid="check")
        report = Node("Still open with no checkout, or TASK still done\nReport only; no replacement or stage", nodeid="report")
        merged = Node("publication.mjs + repair-owner.mjs\nProve merged PR head, original closeout and reopened TASK\nOld local and remote refs: absent or at a proved head\nUnder the task lock, save preparation before Git add", nodeid="merged")
        keep = Node("stages.mjs\nKeep prior canonical report bytes\nbefore a fresh assessor can write", nodeid="archive")

    git = Node("Git (local and origin)\nRegistration, exact refs, commit ancestry and diff", nodeid="git")
    github = Node("GitHub via gh (read only)\nExact open or merged PR and its repository, base and head", nodeid="github")
    sdk = Node("Bundled SDK\nFresh bound stage, not acceptance", nodeid="sdk")

    land >> Edge(label="1: check intended base and PR,\nthen observe settled head") >> check
    resume >> Edge(label="2: check recorded or\nlegacy publication") >> check
    resume >> Edge(label="Open PR; original checkout absent") >> report
    resume >> Edge(label="Retired checkout and merged PR") >> merged
    merged >> Edge(label="Verify the merge and check for open PRs\non the original branch") >> github
    merged >> Edge(label="Fetch origin/develop, verify ancestry\nand check the live original branch") >> git
    merged >> Edge(label="Still done") >> report
    merged >> Edge(label="Restart or reuse one replacement checkout") >> admission
    merged >> Edge(label="Competing open PR, conflicting old ref\nor other unverified evidence") >> hold
    resume >> Edge(label="3: retained checkout and open PR") >> admission
    admission >> Edge(label="4: retained: recheck exact open PR") >> check
    admission >> Edge(label="4: replacement: recheck exact merge\nand open PRs on original branch") >> github
    admission >> Edge(label="4: replacement: check runnable TASK, live base\nand both live branch refs") >> git
    admission >> Edge(label="Stale base, changed TASK or conflicting evidence") >> hold
    check >> Edge(label="Read Git evidence") >> git
    check >> Edge(label="Read open PR") >> github
    check >> Edge(label="Conflict / unverifiable") >> hold
    admission >> Edge(label="5: revised Review / QA") >> keep
    keep >> Edge(label="Verified copy") >> sdk
    keep >> Edge(label="Missing expected / conflicting bytes") >> hold
    admission >> Edge(label="Engineer / Land") >> sdk
