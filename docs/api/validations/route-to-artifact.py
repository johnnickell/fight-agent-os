"""Render the account form export and read flow traced in ../VALIDATIONS.md."""
from pathlib import Path

from diagrams import Cluster, Diagram, Edge, Node

REVISION = "967318f6b1da7070c70e77703f60f3a93aadb3fb"

with Diagram(
    "Account forms | existing implementation\n"
    f"Source: {REVISION}\n"
    "Dotted arrow: direction of runtime data or handoff | B: build | H: HTTP reads",
    filename=str(Path(__file__).with_suffix("")),
    outformat="png",
    show=False,
    direction="TB",
    graph_attr={
        "fontname": "DejaVu Sans", "fontsize": "15", "pad": "0.3", "ranksep": "0.52",
        "labelloc": "t", "splines": "spline",
    },
    node_attr={
        "shape": "box", "style": "rounded,filled", "fillcolor": "white", "labelloc": "c",
        "fontname": "DejaVu Sans", "fontsize": "12", "fixedsize": "false", "height": "0.48",
    },
    edge_attr={"style": "dotted", "color": "#36556e", "fontname": "DejaVu Sans", "fontsize": "10"},
):
    with Cluster("Agent OS | build commands"):
        routes = Node("config/routes/01-api-v1.php\nSlim API routes", nodeid="routes")
        script = Node("scripts/validations.php", nodeid="script")

    with Cluster("Fight Common v2.1.0 | Composer dependency"):
        exporter = Node("ValidationExporter", nodeid="exporter")

    with Cluster("Agent OS | private storage, outside public/"):
        files = Node("var/validations/forms/\n<form_name>.validations.json", nodeid="files")

    with Cluster("Agent OS | HTTP adapters"):
        reader = Node("PublicFormFiles::find()", nodeid="reader")
        action = Node("ReadValidationAction / Responder\nGET: 200, 400, 404 or sanitized 500", nodeid="action")
        middleware = Node("ApiInputValidation\nRejected submission: approved\nmessage or generic field error", nodeid="middleware")

    routes >> Edge(label="B1: supplies routed Actions") >> script
    script >> Edge(label="B2: passes Action classes to export() or check()") >> exporter
    exporter >> Edge(label="B3: exports or compares one file per named form") >> files
    files >> Edge(label="H1: at most one bounded file read") >> reader
    reader >> Edge(label="H2a: metadata for the requested name") >> action
    reader >> Edge(label="H2b: published messages for the rejected form") >> middleware
