"""Render the packaged request and database setup paths; see README.md for traces."""
from pathlib import Path

from diagrams import Cluster, Diagram, Edge, Node

REVISION = "c5c6b93573907b810faaa9e570e23ae45f945c78"


def flow(label):
    return Edge(label=label, style="dotted", color="#185b9d", fontcolor="#185b9d", penwidth="2")


with Diagram(
    "Production artifact | existing runtime flow\n"
    f"Source: {REVISION}\n"
    "Dotted arrows: runtime interactions | P: preparation, R: request",
    filename=str(Path(__file__).with_suffix("")), outformat="png", show=False, direction="LR",
    graph_attr={"fontname": "DejaVu Sans", "fontsize": "16", "pad": "0.25", "splines": "spline", "dpi": "120"},
    node_attr={
        "shape": "box", "style": "rounded,filled", "fillcolor": "white", "fontname": "DejaVu Sans",
        "fontsize": "12", "color": "#526474", "fixedsize": "false", "height": "0.65",
    },
    edge_attr={"fontname": "DejaVu Sans", "fontsize": "10"},
):
    browser = Node("Browser", nodeid="browser")
    database = Node("PostgreSQL\nEnvironment-owned", nodeid="database")

    with Cluster("Private application network | roles and one-offs share one image digest"):
        nginx = Node("NGINX :8443\nTLS files + browser origin\nWrong Host: 421; static allowlist", nodeid="nginx")
        fpm = Node("PHP-FPM :9000\nApplication settings + secrets\npublic/index.php → bootstrap/app.php", nodeid="fpm")
        migration = Node("Doctrine Migrations\nMigration DSN only", nodeid="migration")
        policy = Node("managed_policy.php\nCatalog config", nodeid="policy")

    browser >> flow("R1: HTTPS / canonical Host") >> nginx
    nginx >> flow("R2: private FastCGI") >> fpm
    fpm >> flow("R3: application DSN") >> database
    migration >> flow("P1: migrate schema") >> database
    policy >> flow("P2: preview, then apply catalog") >> database
