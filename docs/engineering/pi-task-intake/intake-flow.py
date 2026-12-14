"""Render the native Pi TASK checkout intake flow."""
from pathlib import Path

from diagrams import Cluster, Diagram, Edge, Node

with Diagram(
    'Native Pi TASK checkout intake | Existing implementation\nDotted arrows: runtime calls or effects',
    filename=str(Path(__file__).with_suffix('')),
    show=False,
    direction='TB',
    graph_attr={'fontname': 'DejaVu Sans', 'pad': '0.25', 'nodesep': '0.4', 'ranksep': '0.55', 'splines': 'polyline'},
    node_attr={'fontname': 'DejaVu Sans', 'shape': 'box', 'fixedsize': 'false', 'labelloc': 'c', 'margin': '0.15,0.1'},
    edge_attr={'fontname': 'DejaVu Sans', 'style': 'dotted'},
):
    terminal = Node('Saved native Pi terminal\nOperator enters Build or Work by TASK', nodeid='terminal')
    with Cluster('Fight Pi Harness — Agent OS intake'):
        input_handler = Node('workflow-extension.ts\nValidate input and resolve request', nodeid='input')
        history = Node('WorkflowAccess.savedWork\nRead admitted Work checkout, not status', nodeid='history')
        lock = Node('repair-owner.mjs: claimBuild\nClaim or retain the TASK owner lock', nodeid='lock')
        selector = Node('task-checkout.mjs: selectTaskCheckout\nValidate and select one exact checkout', nodeid='selector')
        saved = Node('workflow-extension.ts\nSave selection; reserve run for fresh Build only', nodeid='save')
        refusal = Node('Native refusal notice\nNo fallback to main', nodeid='refusal')
        dispatch = Node('stages.mjs: prepareStage\nRequire the selected checkout for every Build role', nodeid='dispatch')
    git = Node('Git registration and committed TASK\nExplicit path, saved Work path, or isolated default', nodeid='git')

    terminal >> Edge(label='1. Interactive input') >> input_handler
    input_handler >> Edge(label='2. Direct Work checks saved history') >> history
    input_handler >> Edge(label='3. Claim TASK') >> lock
    lock >> Edge(label='4. Check candidate') >> selector
    selector >> Edge(label='4a. Verify or allocate worktree') >> git
    selector >> Edge(label='5. Persist exact path') >> saved
    input_handler >> Edge(label='Reject conflicting request') >> refusal
    lock >> Edge(label='Reject busy owner') >> refusal
    selector >> Edge(label='Reject unsafe checkout') >> refusal
    saved >> Edge(label='6. Later, on Build stage request') >> dispatch
