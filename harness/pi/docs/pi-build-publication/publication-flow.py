"""Render the Build publication boundary; see README.md for source traces."""
from pathlib import Path

from diagrams import Cluster, Diagram, Edge, Node

with Diagram(
    "Pi Build publication and recovery | Existing implementation\n"
    "Dotted arrows: ordered runtime calls and evidence flow | Traces: README.md",
    filename=str(Path(__file__).with_suffix("")), outformat="png", show=False, direction="TB",
    graph_attr={"fontname": "DejaVu Sans", "fontsize": "16", "pad": "0.3", "ranksep": "0.8", "dpi": "120"},
    node_attr={"shape": "box", "style": "rounded,filled", "fillcolor": "white", "fixedsize": "false",
               "labelloc": "c", "height": "0.7", "fontname": "DejaVu Sans", "fontsize": "12"},
    edge_attr={"fontname": "DejaVu Sans", "fontsize": "10", "style": "dotted"},
):
    with Cluster("Fight provider | coordinating Pi session"):
        land = Node("stages.mjs\nFirst Land preflight and settlement\nSave verified publication in the outcome", nodeid="land")
        resume = Node("workflow-extension.ts + repair-owner.mjs\nLocate the requested Build\nMatch session, ledger, receipt and checkout", nodeid="resume")
        admission = Node("stages.mjs + repair-owner.mjs\nEvery revision preflight and SDK admission\nRecheck the exact Build's prepared start, receipt, target and PR", nodeid="admission")
        hold = Node("Hold affected action\nReconcile original evidence; do not replay", nodeid="hold")
        check = Node("publication.mjs\nVerify exact open PR head\nRetired at settlement: match origin-tracking ref\nLegacy: prove ancestry and summarize the diff", nodeid="check")
        report = Node("Report only; no stage", nodeid="report")
        revise = Node("Claim the exact Build for writing; reopen it if needed\nRecheck PR and checkout; confirm overlapping edits\nCarry the revision request and its limits into that run", nodeid="revise")
        restore = Node("repair-owner.mjs | Retired checkout, open PR\nUnder the original Build lock, verify retirement, Land, PR and origin ref\nSave the replacement path before Git restores the published head", nodeid="restore")
        merged = Node("publication.mjs + repair-owner.mjs\nMatch prepared start to the exact Build, not a settled Sync\nProve merge, closeout and runnable TASK; check old refs\nUnder the lock, save before adding worktree", nodeid="merged")
        keep = Node("stages.mjs\nKeep prior canonical report bytes\nbefore a fresh assessor can write", nodeid="archive")

    git = Node("Git (local and origin)\nRegistration, exact refs, commit ancestry and diff", nodeid="git")
    github = Node("GitHub via gh (read only)\nExact open or merged PR and its repository, base and head", nodeid="github")
    sdk = Node("Bundled SDK\nFresh bound stage, not acceptance", nodeid="sdk")

    land >> Edge(label="1: check intended base and PR,\nthen observe settled head") >> check
    resume >> Edge(label="2: check recorded or\nlegacy publication") >> check
    resume >> Edge(label="Status or read-only request\nNo lock, checkpoint or allocation") >> report
    resume >> Edge(label="3: authorized revision after retirement\nConfirm local effects for ordinary input before claiming") >> restore
    restore >> Edge(label="Check exact live open PR") >> github
    restore >> Edge(label="Check live origin ref and retirement;\nregister once at published head after checkpoint") >> git
    restore >> Edge(label="Fresh Engineer, then independent assessment\nLand updates only the same PR") >> admission
    restore >> Edge(label="Changed proof or conflicting ownership") >> hold
    resume >> Edge(label="Retired checkout and merged PR") >> merged
    merged >> Edge(label="Verify the merge and check for open PRs\non the original branch") >> github
    merged >> Edge(label="Fetch origin/develop, verify ancestry\nand check the live original branch") >> git
    merged >> Edge(label="Still done") >> report
    merged >> Edge(label="Prepare or reuse one verified replacement\nOld checkout choice is history") >> admission
    merged >> Edge(label="Competing open PR, conflicting old ref\nor other unverified evidence") >> hold
    resume >> Edge(label="3: requested revision on a retained checkout") >> revise
    revise >> Edge(label="Clean head or confirmed matching edits") >> admission
    revise >> Edge(label="Competing writer, changed proof or unconfirmed edits") >> hold
    admission >> Edge(label="4: retained or restored: recheck exact open PR") >> check
    admission >> Edge(label="4: restored: recheck live origin ref and exact candidate") >> git
    admission >> Edge(label="4: after merge: recheck exact merge\nand open PRs on original branch") >> github
    admission >> Edge(label="4: after merge: check runnable TASK, live base\nand both live branch refs") >> git
    admission >> Edge(label="Stale base, changed TASK or conflicting evidence") >> hold
    hold >> Edge(label="Settled refusal before binding:\nrecheck current proof; retry only that stage", constraint="false") >> resume
    check >> Edge(label="Read Git evidence") >> git
    check >> Edge(label="Read open PR") >> github
    check >> Edge(label="Conflict / unverifiable") >> hold
    admission >> Edge(label="5: revised Review / QA") >> keep
    keep >> Edge(label="Verified copy") >> sdk
    keep >> Edge(label="Missing expected / conflicting bytes") >> hold
    admission >> Edge(label="Engineer / Land") >> sdk
