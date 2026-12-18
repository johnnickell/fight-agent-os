"""Draw the retained-draft admission split; see README.md for the source trace."""
from pathlib import Path

from diagrams import Diagram, Edge, Node

REVISION = "b5dd64a9f76e96b81a62b21b0a2eed55d27ffcd5"


def step(label, key):
    return Node(label, nodeid=key)


def flow(label):
    return Edge(label=label, style="dotted", color="#2F577A")


with Diagram(
    "Build admission for a retained draft | existing implementation\n"
    f"Source: {REVISION}\n"
    "Dotted arrows: numbered runtime steps or decisions.",
    filename=str(Path(__file__).with_suffix("")),
    outformat="png",
    show=False,
    direction="TB",
    graph_attr={"fontname": "DejaVu Sans", "fontsize": "16", "pad": "0.25"},
    node_attr={"fontname": "DejaVu Sans", "fontsize": "12", "shape": "box",
               "style": "rounded", "fixedsize": "false", "width": "0", "height": "0.5"},
    edge_attr={"fontname": "DejaVu Sans", "fontsize": "10"},
):
    checkpoint = step("1. Build resume or requested stage\nrepair-owner.mjs checks the draft checkpoint,\nsettlements and registered checkout", "checkpoint")
    lookup = step("2. GitHub PR lookup and exact Git ref\nSaved draft is not live proof", "lookup")
    offline = step("3. Forge unavailable\nRequire the recorded draft and exact live Git ref,\na clean matching checkout and no unresolved Land write", "offline")
    hold = step("Hold the affected action\nNo hosted proof or permission inferred", "hold")
    admit = step("4. stages.mjs prepares the chosen action\nOffline: independent local Review or QA only\nOnline: apply the ordinary action and authority checks", "admit")
    start = step("5. Before worker binding, recheck publication,\nhead, unsettled attempts and relevant report facts\nChanged evidence can prevent startup", "start")

    checkpoint >> flow("verified subject") >> lookup
    lookup >> flow("live match") >> admit
    lookup >> flow("unavailable") >> offline
    lookup >> flow("invalid or conflicting") >> hold
    offline >> flow("local facts verified\nand only local evidence requested") >> admit
    offline >> flow("local facts unverified\nor hosted action requested") >> hold
    admit >> flow("preflight passes") >> start
