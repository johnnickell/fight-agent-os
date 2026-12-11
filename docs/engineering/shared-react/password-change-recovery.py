"""Render the password-change recovery sequence; see README.md for the source traces."""
from pathlib import Path

from diagrams import Diagram, Edge, Node

with Diagram(
    "Password change after an unconfirmed result | Existing implementation\n"
    "Dotted arrows: runtime messages | Read top to bottom | 3a and 3b are alternatives",
    filename=str(Path(__file__).with_suffix("")),
    outformat="png",
    show=False,
    direction="TB",
    graph_attr={
        "fontname": "DejaVu Sans", "pad": "0.3", "dpi": "120", "labelloc": "t",
        "nodesep": "0.8", "ranksep": "0.62", "splines": "line",
    },
    node_attr={
        "fontname": "DejaVu Sans", "shape": "box", "fixedsize": "false",
        "width": "0", "height": "0.45", "labelloc": "c",
    },
    edge_attr={"fontname": "DejaVu Sans", "fontsize": "10", "color": "#475569"},
) as diagram:
    lanes = (
        ("session", "SessionCoordinator\nReact Foundation"),
        ("change", "PasswordChangeService\nReact Foundation"),
        ("storage", "window.localStorage\nBrowser, same origin"),
        ("api", "Account API\nServer, same origin"),
    )
    with diagram.dot.subgraph() as rank:
        rank.attr(rank="same")
        previous = [Node(label, nodeid=key, group=key).nodeid for key, label in lanes]
        for left, right in zip(previous, previous[1:]):
            rank.edge(left, right, style="invis")

    # Reuse the participant columns for each message; vertical lines show time, not calls.
    rows = (
        (1, 2, "1 Reserve marker before fetch\nWrite fails: no POST"),
        (1, 3, "2 If reserved: POST via ApiClient"),
        (3, 1, "3 Reply, if received\nApiClient decodes it"),
        (None, 1, "3a Missing or unconfirmed result\nKeep marker; offer recovery"),
        (1, 2, "3b Definitive result: release\nown marker if still present"),
        (None, 0, "4 After 3a: cookie restore\ndoes not clear the marker"),
        (1, 2, "5 Read marker for reopened page\nIf present: no form or POST"),
        (0, 1, "6 Successful explicit sign-in\ncalls freshSignIn"),
        (1, 2, "7 Remove marker if storage allows"),
    )
    for number, (sender, receiver, label) in enumerate(rows, 1):
        current = [f"{key}_{number}" for key, _ in lanes]
        with diagram.dot.subgraph() as rank:
            rank.attr(rank="same")
            for index, ((key, _), point) in enumerate(zip(lanes, current)):
                if sender is None and index == receiver:
                    rank.node(point, label, group=key, shape="note", fontsize="10")
                else:
                    rank.node(point, group=key, shape="point", height="0", label="", style="invis")
        for start, stop in zip(previous, current):
            diagram.dot.edge(start, stop, dir="none", color="#9CA3AF", weight="20")
        if sender is not None:
            message = Edge(label=label, style="dotted", constraint="false", forward=True)
            diagram.dot.edge(current[sender], current[receiver], **message.attrs)
        previous = current
