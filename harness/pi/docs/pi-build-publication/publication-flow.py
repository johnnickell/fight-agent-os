"""Render the shared Build publication decision; see README.md for source traces."""
from pathlib import Path

from diagrams import Cluster, Diagram, Edge, Node

with Diagram(
    "Pi Build publication recovery | Existing implementation\n"
    "Runtime: 4cee750810b3d405e5a45e2344feee2e450b90b0 | Source trace: README.md\n"
    "Dotted arrows: runtime calls or results, not static dependencies",
    filename=str(Path(__file__).with_suffix("")), outformat="png", show=False, direction="TB",
    graph_attr={"fontname": "DejaVu Sans", "fontsize": "16", "pad": "0.3", "ranksep": "0.8", "dpi": "120", "splines": "spline"},
    node_attr={"shape": "box", "style": "rounded,filled", "fillcolor": "white", "fixedsize": "false",
               "labelloc": "c", "height": "0.6", "fontname": "DejaVu Sans", "fontsize": "12"},
    edge_attr={"fontname": "DejaVu Sans", "fontsize": "10", "style": "dotted"},
):
    with Cluster("Pi coordinator and stage admission"):
        resume = Node("1a. Resume | workflow-extension.ts\nresolveBuild finds the original run", nodeid="resume")
        preflight = Node("1b. Stage preflight | stages.mjs\nprepareStage calls checkPublicationStage", nodeid="preflight")
        recheck = Node("4. Worker startup | stages.mjs\nbeforeSessionStart rechecks publication and candidate\nBind only if the checks pass", nodeid="recheck")
        present = Node("3a. Present what remains | workflow-extension.ts\nHold, continue the original run, finish only retirement,\nor report verified completion without writing", nodeid="present")
        authorize = Node("3b. Check assignment | repair-owner.mjs\nMatch role, run, checkout, candidate and authority\nA local assessment binding cannot authorize Land", nodeid="authorize")
        decision = Node("2. One read-only decision | repair-owner.mjs\npublicationDecision classifies saved evidence and live state\nOrdinary, draft, reopened and restored delivery", nodeid="decision")
        reads = Node("publication.mjs | Read GitHub and origin refs\nReuse observations within this decision\nRetained Simplify or restored Build after unchanged Work:\nlist open first; if empty, verify exact merge", nodeid="reads")
    with Cluster("Effect owners"):
        land = Node("Land | Recheck before writes\nPerform only missing authorized publication", nodeid="land")
        project = Node("Installed fight-project | down\nOwns eligible resource and checkout retirement\nA source hold is not proof of retirement", nodeid="project")

    resume >> Edge(label="resume evidence") >> decision
    preflight >> Edge(label="requested stage") >> decision
    decision >> Edge(label="read current PR and ref evidence") >> reads
    decision >> Edge(label="resume result") >> present
    decision >> Edge(label="stage result") >> authorize
    authorize >> Edge(label="preflight allows SDK startup") >> recheck
    recheck >> Edge(label="fresh decision", constraint="false") >> decision
    recheck >> Edge(label="authorized Land only") >> land
    land >> Edge(label="verified delivery, eligible cleanup") >> project
    present >> Edge(label="pending retirement: recheck original run") >> project
