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
    cli = Node("bin/verify\nBase or full; optional force", nodeid="cli")
    with Cluster("Local runner"):
        select = Node("VerificationScope / LocalVerification\nSelect affected passes (or all)", nodeid="selection")
        skip = Node("Not affected\nNo check and no receipt claim", nodeid="skip")
        verify = Node("LocalVerification::verify\nMatch inputs, log and artifacts", nodeid="verify")
        owners = Node("Owning commands\nPlanning · PHP · Client / HTTPS smoke · Harness", nodeid="owners")
        result = Node("Local results\nRan / reused or failure", nodeid="result")
    receipts = Node("Checkout-local logs\nand success receipts", nodeid="receipts")
    stages = Node("Work · Review · QA · Land\nEach keeps its own duties and decisions", nodeid="stages")

    cli >> Edge(label="1. choose passes") >> select
    select >> Edge(label="2a. unaffected") >> skip
    select >> Edge(label="2b. selected") >> verify
    receipts >> Edge(label="3. prior evidence") >> verify
    verify >> Edge(label="4a. match: reuse") >> result
    verify >> Edge(label="4b. run if forced or no match") >> owners
    owners >> Edge(label="5a. success with stable inputs: retain") >> receipts
    owners >> Edge(label="5b. report outcome") >> result
    result >> Edge(label="6. evidence, not a verdict") >> stages
