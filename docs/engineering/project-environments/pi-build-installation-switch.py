"""Render automatic installation selection for one saved Pi Build."""
from pathlib import Path

from diagrams import Diagram, Edge, Node

with Diagram(
    'Select fight-project on ordinary Build resume | Existing implementation\nDotted arrows: runtime calls or results (some hops omitted)',
    filename=str(Path(__file__).with_suffix('')),
    show=False,
    direction='TB',
    graph_attr={'fontname': 'DejaVu Sans', 'pad': '0.25', 'nodesep': '0.5', 'ranksep': '0.55'},
    node_attr={'fontname': 'DejaVu Sans', 'shape': 'box', 'fixedsize': 'false', 'labelloc': 'c',
               'height': '0.5', 'margin': '0.14,0.09'},
    edge_attr={'fontname': 'DejaVu Sans', 'style': 'dotted'},
):
    request = Node('Owning Pi terminal · workflow-extension.ts\n/skill:build TASK-NNNNN', nodeid='request')
    resume = Node('Build recovery · repair-owner.mjs\nCheck saved selection, managed pilot and settled Work', nodeid='resume')
    native = Node('Native fight-project · ProjectEnvironment\nResolve registration and inspect exact allocation', nodeid='native')
    saved = Node('Native Pi session\nRecord command and reason in the existing checkpoint', nodeid='saved')
    stage = Node('Build dispatch · stages.mjs\nRead the same checkpoint; bind command and runbook', nodeid='stage')
    retain = Node('Allocated or recovering: keep the original command\nUncertain: hold without changing the selection', nodeid='retain')

    request >> Edge(label='1. Resume the original assignment') >> resume
    resume >> Edge(label='2. Query only for an eligible change') >> native
    native >> Edge(label='3a. Unallocated and assignment unchanged') >> saved
    native >> Edge(label='3b. Allocated or uncertain') >> retain
    saved >> Edge(label='4. Continue normal Build') >> stage
