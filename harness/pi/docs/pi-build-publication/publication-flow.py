"""Render Build's publication and recovery flow; see README.md for source traces."""
from pathlib import Path

from diagrams import Cluster, Diagram, Edge, Node

with Diagram(
    "Pi Build publication and recovery | Existing implementation\n"
    "Dotted arrows: ordered runtime calls and evidence flow | Traces: README.md",
    filename=str(Path(__file__).with_suffix("")), outformat="png", show=False, direction="TB",
    graph_attr={"fontname": "DejaVu Sans", "fontsize": "16", "pad": "0.3", "ranksep": "0.65", "dpi": "120"},
    node_attr={"shape": "box", "style": "rounded,filled", "fillcolor": "white", "fixedsize": "false",
               "labelloc": "c", "height": "0.7", "fontname": "DejaVu Sans", "fontsize": "12"},
    edge_attr={"fontname": "DejaVu Sans", "fontsize": "10", "style": "dotted"},
):
    with Cluster("Fight provider | Coordinating Pi session"):
        land = Node("stages.mjs + publication.mjs\n1. First Land: check original repository at preflight and admission\nAt settlement, reconcile the PR with the committed TASK and live origin ref.\nIf the checkout is retired, read origin from the canonical checkout.\nIf publication is uncertain, keep any verified local closeout.", nodeid="land")
        intake = Node("workflow-extension.ts | Terminal input\nNew Build: record original GitHub repository\nRoute a plain revision or Build command", nodeid="intake")
        conversation = Node("Qualified, uncertain or read-only request\nContinue in conversation without claiming\nthe Build or allocating a checkout", nodeid="conversation")
        check = Node("workflow-extension.ts + repair-owner.mjs + publication.mjs\n2. Find original Build; resolve the PR from the receipt or committed TASK\nCheck PR identity before readiness; match its head to the live origin ref", nodeid="check")
        report = Node("Report status only\nNo Build lock or checkout allocation", nodeid="report")
        draft = Node("Verified draft | Keep the same repository, PR, base and branch\nFirst Land refusal can pin identity without proving closeout.\nMatch later heads to settled repair, fresh Review and exact Work supply;\nrecheck the live PR and Git ref. Readiness needs final-head proof.", nodeid="draft")
        closeout = Node("3a. Retained closeout | Keep commit and repair count\nMatch the original repository and checkout. Verify settled receipts\nand ancestry for each applicable Land output after interruption.\nCompare their committed TASK links with live PR history.", nodeid="closeout")
        pending = Node("4a. Land continuation | Use only missing authorized effects\nRecheck receipt history at worker binding. Settlement keeps the\nverified PR and checks the new head against the admitted head.\nA redraft keeps both PR and head; qualify cleanup separately.", nodeid="pending")
        local = Node("Hold the affected delivery step only\nContinue independently authorized local work", nodeid="local")
        retained = Node("3b. Retained checkout\nClaim original Build; verify latest published head\nor confirm matching pending edits\nA later Land can retain the restored checkout", nodeid="retained")
        restore = Node("3c. Open PR, restoration anchored to last Land\nConfirm permission to restore or reuse before claiming\nVerify retirement, exact PR and live origin ref\nSave path before allocating; reuse it on restart", nodeid="restore")
        merged = Node("3d. Merged PR, reopened TASK\nVerify merge, runnable TASK and refs\nClaim original Build; save replacement path\nbefore creating one worktree", nodeid="merged")
        admission = Node("history.mjs + repair-owner.mjs + stages.mjs\n4b. Recheck proof at preflight and worker binding\nKeep the verified checkout change in stage history,\nwith the original model choices and repair counts\nOpen PR: fresh Engineer, then independent assessment\nLand can update only the same open PR", nodeid="admission")
        hold = Node("Hold on changed proof or competing ownership\nVerify the no-start and current proof before retrying its assignment.\nSame-head Work and a reserved repair keep separate holds.\nContinue independent work under its own checks.", nodeid="hold")
    sdk = Node("5. Bundled Pi SDK\nSet up the fresh session", nodeid="sdk")
    with Cluster("Fight admission | beforeSessionStart"):
        extensions = Node("6. authority.mjs\nVerify required loaded extensions\nand governing instructions", nodeid="extensions")
        archive = Node("7. stages.mjs\nVerify and retain prior report bytes\nwhen required", nodeid="archive")
        binding = Node("8. authority.mjs\nBind the trusted assignment\nWorker binding is not acceptance", nodeid="binding")

    intake >> Edge(label="Not a plain ordinary revision") >> conversation
    intake >> Edge(label="Check original Build") >> check
    intake >> Edge(label="New Build: repository for first Land") >> land
    land >> Edge(label="Retained receipt with original repository") >> check
    check >> Edge(label="Status or TASK still done") >> report
    land >> Edge(label="Verified draft; first Land never bound") >> draft
    check >> Edge(label="Unfinished verified draft") >> draft
    draft >> Edge(label="Exact candidate, role checks and remaining authority") >> admission
    check >> Edge(label="Unfinished local closeout or redrafted ready PR") >> closeout
    closeout >> Edge(label="Known outstanding effect") >> pending
    closeout >> Edge(label="Uncertain or ended publication") >> local
    pending >> Edge(label="Identity or effects changed") >> local
    pending >> Edge(label="Unchanged evidence") >> sdk
    check >> Edge(label="Ready PR and matching settled history") >> retained
    check >> Edge(label="Retired or restored source, including later Land:\nqualified shortcut") >> conversation
    check >> Edge(label="Retired source or interrupted restoration; plain request") >> restore
    check >> Edge(label="Reopened after merge") >> merged
    check >> Edge(label="Missing or conflicting proof") >> hold
    retained >> Edge(label="Verified candidate") >> admission
    restore >> Edge(label="One verified replacement") >> admission
    merged >> Edge(label="One verified replacement") >> admission
    admission >> Edge(label="Mismatch or refusal") >> hold
    admission >> Edge(label="Dispatch the stage") >> sdk
    sdk >> Edge(label="Call admission before startup") >> extensions
    extensions >> Edge(label="Checks pass; retention required") >> archive
    extensions >> Edge(label="Checks pass; no retention required") >> binding
    archive >> Edge(label="Retention succeeds") >> binding
