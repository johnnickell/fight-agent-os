"""Render the exact Harness release selection flow; see README.md for source traces."""
from pathlib import Path

from diagrams import Cluster, Diagram, Edge, Node

REVISION = "b522bce7d176abdac7290df542f100a52cf773c5"


def step(label):
    return Edge(label=label, style="dotted", penwidth="2")


with Diagram(
    "Harness exact release selection | existing implementation\n"
    f"Source: {REVISION}\n"
    "Dotted arrows: runtime order or handoff, not static dependencies",
    filename=str(Path(__file__).with_suffix("")),
    outformat="png",
    show=False,
    direction="TB",
    graph_attr={"fontname": "DejaVu Sans", "fontsize": "17", "pad": "0.25",
                "ranksep": "0.6", "nodesep": "0.4", "splines": "spline", "dpi": "120"},
    node_attr={"fontname": "DejaVu Sans", "fontsize": "13", "shape": "box",
               "style": "rounded,filled", "fillcolor": "white", "fixedsize": "false",
               "width": "2.5", "height": "0.55", "color": "#526474"},
    edge_attr={"fontname": "DejaVu Sans", "fontsize": "11", "color": "#185b9d"},
):
    with Cluster("Explicit user actions", graph_attr={"bgcolor": "#eef4fa"}):
        install = Node("install\nReviewed archive, version and digest", nodeid="install")
        select = Node("select\nRetained version and digest", nodeid="select")

    with Cluster("Harness | agent-os-harness", graph_attr={"bgcolor": "#eff8ee", "labeljust": "r"}):
        main = Node("main()\nValidate request and selection scope", nodeid="main")
        prepare = Node("prepare()\nOffline npm install; verify manifest and dependencies\nProbe with Pi; retain the new physical copy", nodeid="prepare")
        retained = Node("retained() + compatibility\nCheck retained archive and installed files\nReuse this operation's Pi probe or run it now", nodeid="retained")
        activate = Node("activate()\nAlign launchers and Pi selection if needed\nBoth point to the same physical release path", nodeid="activate")
        stop = Node("Stop and inspect\nNo automatic alternative selection", nodeid="stop")

    with Cluster("External Pi process", graph_attr={"bgcolor": "#fff7e6", "labeljust": "r"}):
        fresh = Node("pi --no-approve\nLoad the selected physical package", nodeid="fresh")

    install >> step("1a: request install or update") >> main
    select >> step("1b: request retained selection") >> main
    main >> step("2a: install, keyed path absent") >> prepare
    main >> step("2b: keyed path exists") >> retained
    prepare >> step("3: read back the retained copy") >> retained
    retained >> step("4: verified and compatible") >> activate
    retained >> step("Stop: readback or fresh probe fails") >> stop
    activate >> step("5: user launches after inspect succeeds") >> fresh
