"""Render the existing PostgreSQL pilot runtime; see README.md for source traces."""
from pathlib import Path

from diagrams import Cluster, Diagram, Edge, Node

REVISION = "21562066acadcaa9c93d5193281f96a20c0f3c48"


def step(label):
    return Edge(label=label, style="dotted")


with Diagram(
    "PostgreSQL pilot | existing implementation\n"
    f"Source: {REVISION}\n"
    "Dotted arrows: runtime calls in numbered order; R1b refuses the run",
    filename=str(Path(__file__).with_suffix("")),
    outformat="png",
    show=False,
    direction="TB",
    graph_attr={
        "fontname": "DejaVu Sans", "fontsize": "16", "bgcolor": "white",
        "pad": "0.3", "nodesep": "0.5", "ranksep": "0.7",
        "splines": "spline", "dpi": "120",
    },
    node_attr={
        "shape": "box", "style": "rounded,filled", "fillcolor": "white",
        "fontname": "DejaVu Sans", "fontsize": "12", "fontcolor": "#17212b",
        "color": "#526474", "width": "2.1", "height": "0.6", "fixedsize": "false",
    },
    edge_attr={"fontname": "DejaVu Sans", "fontsize": "10", "color": "#526474"},
):
    with Cluster("Trusted host | Docker socket access", graph_attr={"bgcolor": "#eef4fa"}):
        check = Node("bin/backend-postgres-pilot\nrun.php checks checkout", nodeid="admit")
        supervisor = Node("run.php supervisor\nOwns run labels and output", nodeid="supervisor")
        refuse = Node("Exit 2\nNo resources allocated", nodeid="refuse")

    compose = Node("Separate Compose project\nRunning web and postgres_test\nNot reset or removed by the pilot", nodeid="compose")
    with Cluster("Internal network", graph_attr={"bgcolor": "#eff8ee", "labeljust": "r"}):
        runner = Node("PHPUnit runner\nNo Docker socket\nRun-specific writable mounts", nodeid="runner")
        database = Node("PilotPostgres (Testcontainers)\npostgres_test alias\nDatabase storage on tmpfs", nodeid="database")

    cleanup = Node("run.php finally on host\nRemove labeled containers, then network\nCheck container, network and volume absence", nodeid="cleanup")
    check >> step("R1a: admit checkout") >> supervisor
    check >> step("R1b: refuse local\nenvironment files") >> refuse
    supervisor >> step("R2: inspect image IDs,\nlimits and catalogs") >> compose
    supervisor >> step("R3: create network,\nstart and wait for PostgreSQL") >> database
    supervisor >> step("R4: start runner") >> runner
    runner >> step("R5: check identity, reset,\nmigrate and run Postgres suite") >> database
    supervisor >> step("R6: normal exit, startup\nfailure or interruption") >> cleanup
