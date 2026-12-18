"""Draw the local verification decision and evidence flow."""

from pathlib import Path

from diagrams import Cluster, Diagram, Edge, Node

output = Path(__file__).with_suffix("")

with Diagram(
    "Local verification — existing implementation\nDotted arrow = runtime action or evidence flow",
    filename=str(output),
    direction="TB",
    show=False,
    graph_attr={"fontname": "DejaVu Sans", "fontsize": "13", "nodesep": "0.5", "splines": "polyline", "pad": "0.3"},
    node_attr={"fontname": "DejaVu Sans", "fontsize": "11", "shape": "box", "fixedsize": "false", "height": "0.55", "margin": "0.16,0.10", "labelloc": "c"},
    edge_attr={"fontname": "DejaVu Sans", "fontsize": "10", "style": "dotted"},
):
    with Cluster("Build coordination"):
        ledger = Node("Build coordinator\nRecords explicit operator decision\nin the existing ledger", nodeid="ledger")
        dispatch = Node("stages.mjs: prepareStage\nMatch TASK, branch and candidate", nodeid="dispatch")
        stages = Node("Bound Work · Standards and Spec · QA · Land\nOwn checks and decisions; Land discloses scope", nodeid="stages")

    with Cluster("Local verification"):
        cli = Node("bin/verify\nValidate names and force options", nodeid="cli")
        reject = Node("Usage error (exit 2)\nNo PHP bootstrap", nodeid="reject")
        select = Node("VerificationScope / LocalVerification::run\nReport original selection (affected or all)", nodeid="selection")
        apply = Node("LocalVerification::run\nApply named exclusions", nodeid="apply")
        skip = Node("Not affected or excluded by operator\nSeparate results; neither claims a receipt", nodeid="skip")
        verify = Node("LocalVerification::verify\nProbe inputs; match log and artifacts", nodeid="verify")
        owners = Node("Owning commands\nPlanning · PHP · Frontend · HTTPS smoke · Pi Harness", nodeid="owners")
        result = Node("Remaining results\nRan, reused or failed", nodeid="result")
        receipts = Node("Checkout-local logs\nand success receipts", nodeid="receipts")

    ledger >> Edge(label="A. read decision") >> dispatch
    dispatch >> Edge(label="B. carry scope; bind Review") >> stages
    stages >> Edge(label="C. when running gate: pass applicable flags") >> cli
    cli >> Edge(label="1a. reject bad options") >> reject
    cli >> Edge(label="1b. valid: pinned PHP") >> select
    select >> Edge(label="2a. unaffected") >> skip
    select >> Edge(label="2b. selected") >> apply
    apply >> Edge(label="3a. excluded: no pass effects") >> skip
    apply >> Edge(label="3b. remaining: allow pass effects") >> verify
    receipts >> Edge(label="4. check prior evidence", constraint="false") >> verify
    verify >> Edge(label="5a. reuse or prerequisite failure") >> result
    verify >> Edge(label="5b. run if forced or no match") >> owners
    owners >> Edge(label="6a. retain qualified evidence") >> receipts
    owners >> Edge(label="6b. report outcome") >> result
