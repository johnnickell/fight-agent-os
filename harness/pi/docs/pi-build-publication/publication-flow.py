"""Render Build's publication and recovery flow; see README.md for source traces."""
from pathlib import Path

from diagrams import Cluster, Diagram, Edge, Node

with Diagram(
    "Pi Build publication and recovery | Existing implementation\n"
    "Runtime: 26a464c6e9e53622888e77291f5dbaf48b73b696 | Traces: README.md\n"
    "Dotted arrows: ordered runtime calls and evidence flow",
    filename=str(Path(__file__).with_suffix("")), outformat="png", show=False, direction="TB",
    graph_attr={"fontname": "DejaVu Sans", "fontsize": "16", "pad": "0.3", "ranksep": "0.65", "dpi": "120"},
    node_attr={"shape": "box", "style": "rounded,filled", "fillcolor": "white", "fixedsize": "false",
               "labelloc": "c", "height": "0.7", "fontname": "DejaVu Sans", "fontsize": "12"},
    edge_attr={"fontname": "DejaVu Sans", "fontsize": "10", "style": "dotted"},
):
    with Cluster("Fight provider | Coordinating Pi session"):
        land = Node("stages.mjs + publication.mjs\n1. Check the original repository before first Land.\nCreate a draft or adopt the bound existing draft.\nKeep exact local output even if it equals the input.", nodeid="land")
        intake = Node("workflow-extension.ts | Terminal input or coordinator action\nNew Build: record original GitHub repository\nRevision: explicit command or exact-PR tool call", nodeid="intake")
        conversation = Node("Leave the Build and Git unchanged\nNo worker starts", nodeid="conversation")
        check = Node("workflow-extension.ts + repair-owner.mjs + publication.mjs\n2. Find original Build; resolve the PR from the receipt or committed TASK\nCheck PR identity before readiness; match its head to the live origin ref", nodeid="check")
        report = Node("Report status only\nNo Build lock or checkout allocation", nodeid="report")
        draft = Node("Verified draft | Keep the same repository, PR, base and branch\nFirst Land refusal can pin identity without proving closeout.\nMatch later heads to settled repair, fresh Review and exact Work supply;\nrecheck the live PR and Git ref. Readiness needs final-head proof.", nodeid="draft")
        closeout = Node("3a. closeoutCheckpoint | Observe the exact PR and origin ref\nUse the bound Land attempt and verify history.\nReturn the observed draft or forward the still-ready\nPR and ref without looking them up again.", nodeid="closeout")
        pending = Node("4a. Land continuation | Only missing authorized effects\nReuse a verified push or draft. Check again before writing.\nA redraft keeps the PR and head. Pending hosted proof\nholds readiness, not independent evidence.", nodeid="pending")
        ready = Node("4a. publication.mjs | Verify retained readiness\nRequire the original Land action and policy proof\nfor the exact PR, base and head, plus TASK closeout.\nA ready flag alone is not proof.", nodeid="ready")
        local = Node("Hold dependent writes and cleanup\nContinue authorized local evidence on the clean candidate.\nReturn restored original proof to this Build for recheck.", nodeid="local")
        checkpoint = Node("repair-owner.mjs | One retirement decision after verified delivery\nSame decision after first Land, draft takeover, continuation or cleanup-only.\nCheck source and registration, ref removed or verified retained,\nand runtime and saved state absent.", nodeid="checkpoint")
        cleanup = Node("workflow-extension.ts | Continue only pending retirement\nUse the safe checkout and exact original path.\nDo not restore source or repeat publication.", nodeid="cleanup")
        retained = Node("3b. Retained checkout\nClaim original Build; verify latest published head\nor confirm matching pending edits\nA later Land can retain the restored checkout", nodeid="retained")
        restore = Node("3c. Open PR, restoration anchored to last Land\nShow the full request and exact PR\nConfirm local restoration or reuse before claiming\nVerify retirement, exact PR and live origin ref\nSave path before allocating; reuse it on restart", nodeid="restore")
        merged = Node("3d. Merged PR, reopened TASK\nVerify the merged predecessor and runnable TASK\nUse one replacement PR and ref observation per decision\nClaim original Build; save replacement path\nbefore creating one worktree", nodeid="merged")
        admission = Node("history.mjs + repair-owner.mjs + stages.mjs\n4b. Recheck proof at preflight and worker binding\nKeep the verified checkout change in stage history,\nwith the original model choices and repair counts\nOpen PR: fresh Engineer, then independent assessment\nLand can update only the same open PR", nodeid="admission")
        hold = Node("Hold on changed proof or competing ownership\nVerify the no-start and current proof before retrying its assignment.\nSame-head Work and a reserved repair keep separate holds.\nContinue independent work under its own checks.", nodeid="hold")
    with Cluster("Existing resource tools | Retire only eligible resources"):
        retirement = Node("bin/down, bin/runtime and guarded finish\nInspect current state and verify Docker absence before source removal.\nA source-only hold does not block eligible Docker teardown.\nKeep recovery state until filesystem and Git outcomes are verified.", nodeid="retirement")
    sdk = Node("5. Bundled Pi SDK\nSet up the fresh session", nodeid="sdk")
    with Cluster("Fight admission | beforeSessionStart"):
        extensions = Node("6. authority.mjs\nVerify required loaded extensions\nand governing instructions", nodeid="extensions")
        archive = Node("7. stages.mjs\nVerify and retain prior report bytes\nwhen required", nodeid="archive")
        binding = Node("8. authority.mjs\nBind the trusted assignment\nWorker binding is not acceptance", nodeid="binding")

    intake >> Edge(label="Conversation: no revision operation requested") >> conversation
    intake >> Edge(label="Check original Build") >> check
    intake >> Edge(label="New Build: repository for first Land") >> land
    land >> Edge(label="Retained receipt with original repository") >> check
    check >> Edge(label="Status or TASK still done") >> report
    land >> Edge(label="Verified draft; first Land never bound") >> draft
    check >> Edge(label="Unfinished verified draft") >> draft
    draft >> Edge(label="Exact candidate, role checks and remaining authority") >> admission
    check >> Edge(label="Retained Land output or redrafted PR") >> closeout
    closeout >> Edge(label="No PR or still draft") >> pending
    closeout >> Edge(label="Unfinished PR appears ready") >> ready
    closeout >> Edge(label="Uncertain or ended publication") >> local
    pending >> Edge(label="Identity or effects changed") >> local
    pending >> Edge(label="Dispatch remaining Land work") >> sdk
    ready >> Edge(label="Proof missing or does not match") >> local
    ready >> Edge(label="Delivery verified") >> checkpoint
    closeout >> Edge(label="Still ready: forward observed subject") >> check
    check >> Edge(label="Verified ready publication; ordinary Build intake") >> checkpoint
    checkpoint >> Edge(label="Remaining or unverified effects") >> cleanup
    checkpoint >> Edge(label="Verified complete, including qualified retained ref") >> report
    cleanup >> Edge(label="Check and finish remaining retirement") >> retirement
    check >> Edge(label="Same ready PR selected for revision") >> retained
    check >> Edge(label="Revision needs restoration or reuse after interruption") >> restore
    check >> Edge(label="Reopened after merge") >> merged
    check >> Edge(label="Missing or conflicting proof") >> hold
    retained >> Edge(label="Verified candidate") >> admission
    restore >> Edge(label="Consent and one verified replacement") >> admission
    restore >> Edge(label="Decline: no local work") >> conversation
    merged >> Edge(label="One verified replacement") >> admission
    admission >> Edge(label="Mismatch or refusal") >> hold
    admission >> Edge(label="Dispatch the stage") >> sdk
    sdk >> Edge(label="Call admission before startup") >> extensions
    extensions >> Edge(label="Checks pass; retention required") >> archive
    extensions >> Edge(label="Checks pass; no retention required") >> binding
    archive >> Edge(label="Retention succeeds") >> binding
