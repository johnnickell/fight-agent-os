"""Render exact worktree retirement and guarded cleanup; see README.md for source traces."""
from pathlib import Path
from diagrams import Cluster, Diagram, Edge, Node

REVISION = "e071423d6bd9cb11382c8c801e6a970d49340594"
with Diagram(
    "Worktree binding retirement | existing supplier implementation\n"
    f"Source: {REVISION}\n"
    "Dotted arrows: runtime operations or data flow",
    filename=str(Path(__file__).with_suffix("")), show=False, outformat="png", direction="TB",
    graph_attr={"fontname": "DejaVu Sans", "fontsize": "16", "dpi": "110", "pad": "0.3", "ranksep": "0.62",
                "labelloc": "t", "splines": "polyline"},
    node_attr={"shape": "box", "style": "rounded,filled", "fillcolor": "white", "fontname": "DejaVu Sans",
               "fontsize": "12", "fixedsize": "false", "height": "0.55", "labelloc": "c"},
    edge_attr={"style": "dotted", "fontname": "DejaVu Sans", "fontsize": "10"},
):
    proof = Node("Consumer-owned proof\nSaved outside disposable source", nodeid="proof")
    with Cluster("Canonical local Fight supplier"):
        plan = Node("DomainCommand::plan\nPreview exact removal", nodeid="plan")
        apply = Node("DomainCommand::apply\nRecheck plan under writer lock", nodeid="apply")
        registry = Node("DomainBinding::persist > hosts.json\nBinding removal + result in one atomic rename", nodeid="registry")
        guard = Node("DomainRetirement::guard\nRecheck saved proof and native phase under writer lock\nWrong phase or uncertain proof: no command starts", nodeid="guard")
    effect = Node("Independent consumer guard + effect\nRemove source (registered) or saved state (removed)\nComplete synchronously with lock descriptor open", nodeid="effect")
    plan >> Edge(label="1a. Save proof") >> proof
    plan >> Edge(label="1b. Apply exact plan") >> apply
    apply >> Edge(label="2. Commit before consuming plan") >> registry
    proof >> Edge(label="3a. Pass saved proof + requested phase") >> guard
    registry >> Edge(label="3b. Read matching result under lock") >> guard
    guard >> Edge(label="4. Start guarded command with inherited lock") >> effect
