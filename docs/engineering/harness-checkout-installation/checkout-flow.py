"""Render the checkout installer flow; see README.md for source traces."""
from pathlib import Path

from diagrams import Cluster, Diagram, Edge, Node

REVISION = "8bc9d65d7f6cf1f49e3ee050200817968ed9624a"


def step(label):
    return Edge(label=f"  {label}  ", style="dotted", penwidth="2")


with Diagram(
    "Harness checkout installation | existing implementation\n"
    f"Source: {REVISION}\n"
    "Dotted arrows: runtime handoff; branches labeled by command or condition",
    filename=str(Path(__file__).with_suffix("")),
    outformat="png", show=False, direction="TB",
    graph_attr={"fontname": "DejaVu Sans", "fontsize": "16", "pad": "0.25",
                "ranksep": "0.56", "nodesep": "0.4", "splines": "spline", "dpi": "120"},
    node_attr={"fontname": "DejaVu Sans", "fontsize": "12", "shape": "box",
               "style": "rounded,filled", "fillcolor": "white", "fixedsize": "false",
               "height": "0.5", "color": "#526474"},
    edge_attr={"fontname": "DejaVu Sans", "fontsize": "11", "color": "#185b9d"},
):
    wrapper = Node("bin/install-harness\nExplicit command from a checkout", nodeid="wrapper")
    with Cluster("Harness | agent-os-harness", graph_attr={"bgcolor": "#eef4fa"}):
        inventory = Node("checkoutInput()\nnpm shipped files + runtime lock → content ID", nodeid="inventory")
        select = Node("select()\nLook up the physical path by content ID", nodeid="select")
        prepare = Node("prepare()\nCopy shipped files, install locked runtime deps\nProbe Pi, seal physical copy with snapshot.json", nodeid="prepare")
        verify = Node("select(): verify the retained copy\nretainedSnapshot() checks receipt and files\nReuse the preparation probe or call qualify()", nodeid="verify")
        activate = Node("activate()\nPoint Pi settings and owned launchers\nto the same retained package", nodeid="activate")
        check = Node("checkCheckout()\nVerify registration, receipt, installed tree,\ncheckout ID and owned launchers; no selection writes", nodeid="check")
        result = Node("Exit 0 if current\nOtherwise diagnose without installing", nodeid="result")
    future = Node("New Pi session\nLoads the selected physical package", nodeid="future")

    wrapper >> step("I1: bare command") >> inventory >> step("I2: identify copy") >> select
    select >> step("I3a: copy absent") >> prepare >> step("I4: verify retained copy") >> verify
    select >> step("I3b: copy present") >> verify
    verify >> step("I5: only after verification and Pi probe") >> activate
    activate >> step("I6: next launch") >> future
    wrapper >> step("C1: --check") >> check >> step("C2: report") >> result
