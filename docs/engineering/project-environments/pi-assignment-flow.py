"""Render the Pi-to-project-command boundary for one assigned TASK."""
from pathlib import Path

from diagrams import Cluster, Diagram, Edge, Node

with Diagram(
    'Pi and fight-project | Existing TASK lifecycle\nDotted arrows: runtime calls or results, with intermediate steps omitted',
    filename=str(Path(__file__).with_suffix('')),
    show=False,
    direction='TB',
    graph_attr={'fontname': 'DejaVu Sans', 'pad': '0.25', 'nodesep': '0.35', 'ranksep': '0.38',
                'splines': 'polyline'},
    node_attr={'fontname': 'DejaVu Sans', 'shape': 'box', 'fixedsize': 'false', 'labelloc': 'c',
               'width': '1.5', 'height': '0.5', 'margin': '0.13,0.09'},
    edge_attr={'fontname': 'DejaVu Sans', 'style': 'dotted'},
):
    with Cluster('Pi · intent, authority and evidence'):
        owner = Node('1. Pi binds the action\nworkflow-extension.ts / repair-owner.mjs\nOriginal run, stage authority, publication evidence', nodeid='owner')
        allocate = Node('A · Build / Work\nSaved project selection', nodeid='allocate')
        retire = Node('B · Land / original Build resume\nVerified PR, head and original outcome', nodeid='retire')
        restore = Node('C · Sync after retirement\nOriginal open PR and published head', nodeid='restore')
        launcher = Node('project-command.mjs · runProject\nPass exact assignment and applicable inputs', nodeid='launcher')
    native = Node('fight-project · ProjectEnvironment.php\nAllocate or restore with Worktrunk\nFor down: Docker first, then guarded retirement', nodeid='native')
    use = Node('Pi checks the result\nBind the checkout or record retirement / hold\nContinue Sync only on the original PR', nodeid='use')

    owner >> Edge() >> [allocate, retire, restore]
    allocate >> Edge(label='2A. worktree') >> launcher
    retire >> Edge(label='2B. down') >> launcher
    restore >> Edge(label='2C. worktree at PR head') >> launcher
    launcher >> Edge(label='3. Execute command') >> native
    native >> Edge(label='4. Structured result or failure') >> use
